<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\ClaimedActions;

use App\Application\ContactSubmission\UseCases\ProcessContactSubmissionUseCase;
use App\Application\Contracts\Conversion\AdPlatformConversionAdapterInterface;
use App\Application\Contracts\EmailValidationServiceInterface;
use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Application\Conversion\CallTracking\UseCases\ProcessCallLeadConversionUseCase;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\QuoteConversionDetailsDTO;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Application\Conversion\UseCases\ProcessLeadConversionUseCase;
use App\Application\Conversion\UseCases\ProcessQuoteConversionUseCase;
use App\Domain\ContactSubmission\Events\ContactFormProcessedEvent;
use App\Domain\ContactSubmission\Events\ContactFormProcessingFailedEvent;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\TestCase;
use Throwable;

#[CoversClass(ProcessContactSubmissionUseCase::class)]
#[CoversClass(ProcessLeadConversionUseCase::class)]
#[CoversClass(ProcessQuoteConversionUseCase::class)]
#[CoversClass(ProcessCallLeadConversionUseCase::class)]
final class ClaimedActionPipelinesTest extends TestCase
{
    use DatabaseTransactions;

    private const string CALLER_PHONE = '+447911123456';

    private const string TRACKING_NUMBER = '+441632960777';

    /** More runs than any bounded action can need. */
    private const int RUN_CEILING = 20;

    private int $vendorCalls = 0;

    private Closure $duringVendorCall;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([ContactFormProcessedEvent::class, ContactFormProcessingFailedEvent::class]);
        $this->duringVendorCall = static fn(): null => null;
        $this->bindHelpScout();
        $this->bindAdPlatform();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pipelines(): iterable
    {
        yield 'HelpScout conversation' => ['helpscout'];
        yield 'lead conversion' => ['lead_received'];
        yield 'quote conversion' => ['quote_issued'];
        yield 'call lead conversion' => ['call_lead'];
    }

    #[Test]
    #[DataProvider('pipelines')]
    public function a_transient_failure_returns_the_action_to_pending_with_the_next_delay(string $pipeline): void
    {
        $this->freezeSecond();
        $outage = new ExternalServiceUnavailableException('Vendor');
        $this->duringVendorCall = static fn(): never => throw $outage;
        [$ownerId, $actionId] = $this->insertAction($pipeline);

        $thrown = $this->processCatching($pipeline, $ownerId, $actionId);

        self::assertInstanceOf(ExternalServiceUnavailableException::class, $thrown);
        self::assertSame($outage, $thrown->getPrevious());
        self::assertSame(60, $thrown->retryAfter);
        $row = $this->row($pipeline, $actionId);
        self::assertSame('pending', $row->status);
        self::assertSame(1, $row->attempts);
        self::assertNull($row->claim_token);
        self::assertSame(
            CarbonImmutable::now()->addSeconds(60)->getTimestamp(),
            CarbonImmutable::parse((string) $row->next_attempt_at)->getTimestamp(),
        );
    }

    #[Test]
    #[DataProvider('pipelines')]
    public function the_fifth_transient_failure_ends_the_action_failed(string $pipeline): void
    {
        $this->duringVendorCall = static fn(): never => throw new ExternalServiceUnavailableException('Vendor');
        [$ownerId, $actionId] = $this->insertAction($pipeline);
        $lastThrown = null;

        for ($run = 0; $run < self::RUN_CEILING && $this->row($pipeline, $actionId)->status === 'pending'; $run++) {
            DB::table(self::table($pipeline))->where('id', $actionId)->update(['next_attempt_at' => DB::raw('now()')]);
            $lastThrown = $this->processCatching($pipeline, $ownerId, $actionId);
        }

        self::assertNull($lastThrown);
        self::assertSame(5, $this->vendorCalls);
        $row = $this->row($pipeline, $actionId);
        self::assertSame('failed', $row->status);
        self::assertSame(5, $row->attempts);
        self::assertStringEndsWith('External service unavailable', (string) $row->error_message);
    }

    #[Test]
    #[DataProvider('pipelines')]
    public function a_permanent_failure_ends_the_action_failed_and_reaches_the_job(string $pipeline): void
    {
        $rejection = new InvalidApiRequestException('Vendor');
        $this->duringVendorCall = static fn(): never => throw $rejection;
        [$ownerId, $actionId] = $this->insertAction($pipeline);

        self::assertSame($rejection, $this->processCatching($pipeline, $ownerId, $actionId));

        $row = $this->row($pipeline, $actionId);
        self::assertSame('failed', $row->status);
        self::assertSame($rejection->getMessage(), $row->error_message);
        self::assertNull($row->claim_token);
    }

    /**
     * @return iterable<string, array{string, ?Throwable}>
     */
    public static function pipelinesByVendorAnswer(): iterable
    {
        foreach (self::pipelines() as $name => [$pipeline]) {
            yield "{$name}, accepted" => [$pipeline, null];
            yield "{$name}, unavailable" => [$pipeline, new ExternalServiceUnavailableException('Vendor')];
            yield "{$name}, rejected" => [$pipeline, new InvalidApiRequestException('Vendor')];
        }
    }

    #[Test]
    #[DataProvider('pipelinesByVendorAnswer')]
    public function a_worker_that_lost_its_claim_leaves_the_new_owners_row_alone(string $pipeline, ?Throwable $answer): void
    {
        [$ownerId, $actionId] = $this->insertAction($pipeline);
        $newToken = Str::uuid()->toString();
        $this->duringVendorCall = static function () use ($pipeline, $actionId, $newToken, $answer): void {
            DB::table(self::table($pipeline))->where('id', $actionId)->update(['claim_token' => $newToken]);
            if ($answer !== null) {
                throw $answer;
            }
        };

        self::assertNull($this->processCatching($pipeline, $ownerId, $actionId));

        self::assertSame(1, $this->vendorCalls);
        $row = $this->row($pipeline, $actionId);
        self::assertSame('processing', $row->status);
        self::assertSame($newToken, $row->claim_token);
        self::assertNull($row->error_message);
        Event::assertNothingDispatched();
    }

    /**
     * @return iterable<string, array{Throwable, int, string}>
     */
    public static function finalHelpScoutFailures(): iterable
    {
        yield 'rejected' => [new InvalidApiRequestException('HelpScout'), 0, 'API request validation failed'];
        yield 'unavailable on the last attempt' => [new ExternalServiceUnavailableException('HelpScout'), 4, 'External service unavailable'];
    }

    #[Test]
    #[DataProvider('finalHelpScoutFailures')]
    public function a_failed_contact_form_alert_carries_the_vendor_error_text(Throwable $failure, int $earlierAttempts, string $expected): void
    {
        $this->duringVendorCall = static fn(): never => throw $failure;
        [$submissionId, $actionId] = $this->insertAction('helpscout', ['attempts' => $earlierAttempts]);

        $this->processCatching('helpscout', $submissionId, $actionId);

        Event::assertDispatchedTimes(ContactFormProcessingFailedEvent::class, 1);
        Event::assertDispatched(
            ContactFormProcessingFailedEvent::class,
            static fn(ContactFormProcessingFailedEvent $event): bool => $event->submissionId === $submissionId
                && $event->exceptionMessage === $expected
                && $event->emailValid === true,
        );
    }

    private function processCatching(string $pipeline, string $ownerId, string $actionId): ?Throwable
    {
        try {
            $this->process($pipeline, $ownerId, $actionId);
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }

    private function process(string $pipeline, string $ownerId, string $actionId): void
    {
        match ($pipeline) {
            'helpscout' => $this->app->make(ProcessContactSubmissionUseCase::class)->execute($ownerId, $actionId),
            'lead_received' => $this->app->make(ProcessLeadConversionUseCase::class)->execute($ownerId, $actionId, AdPlatform::Google),
            'quote_issued' => $this->app->make(ProcessQuoteConversionUseCase::class)->execute(
                $ownerId,
                $actionId,
                new QuoteConversionDetailsDTO(100.0, '2026-06-01T12:00:00+00:00'),
                AdPlatform::Google,
            ),
            'call_lead' => $this->app->make(ProcessCallLeadConversionUseCase::class)
                ->execute($ownerId, $actionId, self::CALLER_PHONE, AdPlatform::Google),
        };
    }

    private function callVendor(): void
    {
        $this->vendorCalls++;
        ($this->duringVendorCall)();
    }

    private function bindHelpScout(): void
    {
        $client = Mockery::mock(ConversationWriteClientInterface::class);
        $client->allows('createConversationFromCustomer')->andReturnUsing(function (): int {
            $this->callVendor();

            return 12345;
        });
        $lookup = Mockery::mock(ContactConversationLookupInterface::class);
        $lookup->allows('findMatches')->andReturn([]);
        $emailValidator = Mockery::mock(EmailValidationServiceInterface::class);
        $emailValidator->allows('looksDeliverable')->andReturnTrue();

        $this->app->instance(ConversationWriteClientInterface::class, $client);
        $this->app->instance(ContactConversationLookupInterface::class, $lookup);
        $this->app->instance(EmailValidationServiceInterface::class, $emailValidator);
    }

    private function bindAdPlatform(): void
    {
        $adapter = Mockery::mock(AdPlatformConversionAdapterInterface::class);
        $adapter->allows('platform')->andReturn(AdPlatform::Google);
        $adapter->allows('extractUnvalidatedClickId')->andReturn('CjwKCAjwTestGclid12345');
        $adapter->allows('upload')->andReturnUsing(function (): void {
            $this->callVendor();
        });

        $this->app->instance(AdPlatformAdapterResolverService::class, new AdPlatformAdapterResolverService([$adapter]));
    }

    private static function table(string $pipeline): string
    {
        return $pipeline === 'call_lead'
            ? 'customer_service.call_tracking_actions'
            : 'customer_service.contact_submission_actions';
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array{string, string} The owning submission or visit, and the action
     */
    private function insertAction(string $pipeline, array $overrides = []): array
    {
        $actionId = Str::uuid()->toString();
        $ownerId = $pipeline === 'call_lead' ? $this->insertVisit() : $this->insertSubmission();

        DB::table(self::table($pipeline))->insert([
            'id' => $actionId,
            'status' => 'pending',
            'attempts' => 0,
            ...($pipeline === 'call_lead' ? [
                'call_tracking_visit_id' => $ownerId,
                'call_tracking_call_id' => $this->insertCall(),
                'ad_platform' => 'google',
            ] : [
                'contact_submission_id' => $ownerId,
                'action_type' => $pipeline,
                'ad_platform' => $pipeline === 'helpscout' ? null : 'google',
            ]),
            ...$overrides,
        ]);

        return [$ownerId, $actionId];
    }

    private function insertSubmission(): string
    {
        $id = Str::uuid()->toString();

        DB::table('public_ingest.contact_submissions')->insert([
            'id' => $id,
            'name' => 'Pipeline Test',
            'email' => 'pipeline-test@example.com',
            'reason' => 'product_information',
            'message' => 'Seeded by ClaimedActionPipelinesTest',
            'client_timestamp' => '2026-06-01T09:00:00+00:00',
            'ip_address' => '127.0.0.1',
        ]);

        return $id;
    }

    private function insertVisit(): string
    {
        $id = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_visits')->insert([
            'id' => $id,
            'gclid' => 'CjwKCAjwTestGclid12345',
            'marketing_consent_granted' => true,
            'tracking_number_shown' => self::TRACKING_NUMBER,
            'ip_address' => '127.0.0.1',
        ]);

        return $id;
    }

    private function insertCall(): string
    {
        $id = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_calls')->insert([
            'id' => $id,
            'call_sid' => 'CA' . \str_replace('-', '', $id),
            'tracking_number_dialled' => self::TRACKING_NUMBER,
            'caller_phone_number' => self::CALLER_PHONE,
            'call_status' => 'initiated',
        ]);

        return $id;
    }

    private function row(string $pipeline, string $actionId): stdClass
    {
        $row = DB::table(self::table($pipeline))->where('id', $actionId)->first();
        self::assertInstanceOf(stdClass::class, $row);

        return $row;
    }
}
