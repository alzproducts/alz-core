<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Conversion\CallTracking;

use App\Application\Contracts\Conversion\AdPlatformConversionAdapterInterface;
use App\Application\Contracts\Conversion\CallTracking\CallConversionDispatcherInterface;
use App\Application\Conversion\CallTracking\Commands\CallLeadConversionCommand;
use App\Application\Conversion\CallTracking\UseCases\CleanupStaleCallTrackingActionsUseCase;
use App\Application\Conversion\CallTracking\UseCases\ProcessCallLeadConversionUseCase;
use App\Application\Conversion\ConversionUploadDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use stdClass;
use Tests\TestCase;
use Throwable;

/**
 * Postgres `now()` is fixed for the whole transaction, so time passes here by ageing the row.
 */
#[CoversClass(CleanupStaleCallTrackingActionsUseCase::class)]
#[CoversClass(ProcessCallLeadConversionUseCase::class)]
final class CallTrackingActionRecoveryTest extends TestCase
{
    use DatabaseTransactions;

    private const string TABLE = 'customer_service.call_tracking_actions';

    private const string MIGRATION = 'database/migrations/2026_12_21_200000_add_lease_columns_to_customer_service_call_tracking_actions.php';

    private const string GCLID = 'CjwKCAjwTestGclid12345';

    private const string CALLER_PHONE = '+447911123456';

    private const string TRACKING_NUMBER = '+441632960777';

    /** More runs than any bounded action can need. */
    private const int RUN_CEILING = 20;

    /** @var CallConversionDispatcherInterface&object{commands: list<CallLeadConversionCommand>} */
    private CallConversionDispatcherInterface $dispatcher;

    /** @var AdPlatformConversionAdapterInterface&object{uploads: list<ConversionUploadDTO>, duringUpload: ?Closure} */
    private AdPlatformConversionAdapterInterface $adapter;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->dispatcher = new class implements CallConversionDispatcherInterface {
            /** @var list<CallLeadConversionCommand> */
            public array $commands = [];

            #[Override]
            public function dispatchCallLeadConversion(CallLeadConversionCommand $command): void
            {
                $this->commands[] = $command;
            }
        };

        $this->adapter = new class implements AdPlatformConversionAdapterInterface {
            /** @var list<ConversionUploadDTO> */
            public array $uploads = [];

            public ?Closure $duringUpload = null;

            #[Override]
            public function platform(): AdPlatform
            {
                return AdPlatform::Google;
            }

            #[Override]
            public function supports(ConversionType $type): bool
            {
                return true;
            }

            #[Override]
            public function extractUnvalidatedClickId(MarketingAttribution $attribution): ?string
            {
                return $attribution->gclid;
            }

            #[Override]
            public function upload(ConversionType $type, ConversionUploadDTO $data): void
            {
                $this->uploads[] = $data;
                if ($this->duringUpload !== null) {
                    ($this->duringUpload)();
                }
            }
        };

        $this->app->instance(CallConversionDispatcherInterface::class, $this->dispatcher);
        $this->app->instance(AdPlatformAdapterResolverService::class, new AdPlatformAdapterResolverService([$this->adapter]));
    }

    #[Test]
    public function an_action_stranded_in_processing_is_picked_up_again_and_completes(): void
    {
        $visitId = $this->insertVisit();
        $id = $this->insertAction($visitId, $this->insertCall(), self::stranded());

        $this->sweep();
        $commands = $this->commandsFor($id);
        self::assertCount(1, $commands);
        $this->process($commands[0]);

        self::assertSame($visitId, $commands[0]->visitId->value);
        self::assertCount(1, $this->adapter->uploads);
        self::assertSame(self::GCLID, $this->adapter->uploads[0]->clickId);
        self::assertSame(self::CALLER_PHONE, $this->adapter->uploads[0]->phone);
        $row = $this->row($id);
        self::assertSame('completed', $row->status);
        self::assertSame(2, $row->attempts);
        self::assertNull($row->claim_token);
        self::assertNotNull($row->completed_at);
    }

    #[Test]
    public function an_action_stranded_in_processing_ends_failed_when_the_platform_rejects_it(): void
    {
        $id = $this->insertAction($this->insertVisit(), $this->insertCall(), self::stranded());
        $rejection = new InvalidApiRequestException('Google Ads');
        $this->adapter->duringUpload = static fn(): never => throw $rejection;

        $this->sweep();
        self::assertSame($rejection, $this->processCatching($this->commandsFor($id)[0]));

        $row = $this->row($id);
        self::assertSame('failed', $row->status);
        self::assertSame($rejection->getMessage(), $row->error_message);
    }

    #[Test]
    public function an_action_still_inside_its_time_limit_is_left_alone(): void
    {
        $id = $this->insertAction($this->insertVisit(), $this->insertCall(), [
            ...self::stranded(),
            'processing_started_at' => DB::raw("now() - interval '100 seconds'"),
        ]);

        $this->sweep();

        self::assertSame('processing', $this->row($id)->status);
        self::assertSame([], $this->commandsFor($id));
    }

    #[Test]
    public function a_stranded_action_without_a_linked_call_ends_failed(): void
    {
        $id = $this->insertAction($this->insertVisit(), null, self::stranded());

        $this->sweep();

        $row = $this->row($id);
        self::assertSame('failed', $row->status);
        self::assertSame('Call action has no linked call with a valid caller phone', $row->error_message);
        self::assertSame([], $this->commandsFor($id));
    }

    #[Test]
    public function a_pending_action_whose_job_was_lost_is_dispatched_again_once(): void
    {
        $id = $this->insertAction($this->insertVisit(), $this->insertCall(), [
            'created_at' => DB::raw("now() - interval '11 minutes'"),
        ]);

        $this->sweep();
        $this->sweep();

        self::assertCount(1, $this->commandsFor($id));
        self::assertSame('pending', $this->row($id)->status);
    }

    #[Test]
    public function a_pending_action_waiting_for_its_next_attempt_is_neither_dispatched_nor_claimed(): void
    {
        $visitId = $this->insertVisit();
        $id = $this->insertAction($visitId, $this->insertCall(), [
            'created_at' => DB::raw("now() - interval '1 hour'"),
            'next_attempt_at' => DB::raw("now() + interval '5 minutes'"),
        ]);

        $this->sweep();
        $this->processAction($visitId, $id);

        self::assertSame([], $this->commandsFor($id));
        self::assertSame([], $this->adapter->uploads);
        self::assertSame('pending', $this->row($id)->status);
    }

    #[Test]
    public function a_second_job_started_during_the_upload_does_not_upload_again(): void
    {
        $visitId = $this->insertVisit();
        $id = $this->insertAction($visitId, $this->insertCall());
        $secondRuns = 0;
        $this->adapter->duringUpload = function () use ($visitId, $id, &$secondRuns): void {
            $this->adapter->duringUpload = null;
            $secondRuns++;
            $this->processAction($visitId, $id);
        };

        $this->processAction($visitId, $id);

        self::assertSame(1, $secondRuns);
        self::assertCount(1, $this->adapter->uploads);
        $row = $this->row($id);
        self::assertSame('completed', $row->status);
        self::assertSame(1, $row->attempts);
    }

    #[Test]
    public function a_second_job_started_at_the_first_action_query_does_not_upload_again(): void
    {
        $visitId = $this->insertVisit();
        $id = $this->insertAction($visitId, $this->insertCall());
        $secondRuns = 0;
        // intentional: a claim that read the status before writing it would let both jobs see `pending` here
        DB::listen(function (QueryExecuted $query) use ($visitId, $id, &$secondRuns): void {
            if ($secondRuns > 0 || ! \str_contains($query->sql, 'call_tracking_actions')) {
                return;
            }

            $secondRuns++;
            $this->processAction($visitId, $id);
        });

        $this->processAction($visitId, $id);

        self::assertSame(1, $secondRuns);
        self::assertCount(1, $this->adapter->uploads);
        $row = $this->row($id);
        self::assertSame('completed', $row->status);
        self::assertSame(1, $row->attempts);
    }

    #[Test]
    public function a_job_that_lost_its_claim_cannot_overwrite_the_new_owners_status(): void
    {
        $visitId = $this->insertVisit();
        $id = $this->insertAction($visitId, $this->insertCall());
        $newToken = Str::uuid()->toString();
        $this->adapter->duringUpload = static function () use ($id, $newToken): void {
            DB::table(self::TABLE)->where('id', $id)->update(['claim_token' => $newToken]);
        };

        $this->processAction($visitId, $id);

        $row = $this->row($id);
        self::assertSame('processing', $row->status);
        self::assertSame($newToken, $row->claim_token);
    }

    #[Test]
    public function an_action_that_keeps_failing_ends_failed_after_five_attempts(): void
    {
        $visitId = $this->insertVisit();
        $id = $this->insertAction($visitId, $this->insertCall());
        $this->adapter->duringUpload = static fn(): never => throw new ExternalServiceUnavailableException('Google Ads');

        for ($run = 0; $run < self::RUN_CEILING && $this->row($id)->status === 'pending'; $run++) {
            DB::table(self::TABLE)->where('id', $id)->update(['next_attempt_at' => DB::raw('now()')]);
            $this->processActionCatching($visitId, $id);
        }

        $row = $this->row($id);
        self::assertSame('failed', $row->status);
        self::assertSame(5, $row->attempts);
        self::assertCount(5, $this->adapter->uploads);
        self::assertSame('Retries exhausted: External service unavailable', $row->error_message);
    }

    #[Test]
    public function an_action_that_crashes_its_worker_every_time_ends_failed_after_five_uploads(): void
    {
        $visitId = $this->insertVisit();
        $id = $this->insertAction($visitId, $this->insertCall());
        $this->adapter->duringUpload = static fn(): never => throw new RuntimeException('worker killed');

        for ($run = 0; $run < self::RUN_CEILING && $this->row($id)->status !== 'failed'; $run++) {
            $this->processActionCatching($visitId, $id);
            DB::table(self::TABLE)->where('id', $id)->update(['processing_started_at' => DB::raw("now() - interval '7 minutes'")]);
            $this->sweep();
        }

        $row = $this->row($id);
        self::assertSame('failed', $row->status);
        self::assertSame('Attempt limit exceeded', $row->error_message);
        self::assertCount(5, $this->adapter->uploads);
    }

    #[Test]
    public function the_migration_links_an_unfinished_action_to_its_only_submitted_call(): void
    {
        $callId = $this->insertCall();
        $this->insertCall();
        $this->markSubmitted($callId);
        $id = $this->insertAction($this->insertVisit(), null, self::stranded());

        $this->runMigrationBackfill();

        self::assertSame($callId, $this->row($id)->call_tracking_call_id);
    }

    #[Test]
    public function the_migration_leaves_an_action_with_two_submitted_calls_or_a_final_status_unlinked(): void
    {
        $firstCallId = $this->insertCall();
        $this->markSubmitted($firstCallId);
        $visitId = $this->insertVisit();
        $completedId = $this->insertAction($visitId, null, ['status' => 'completed']);

        $this->runMigrationBackfill();
        self::assertNull($this->row($completedId)->call_tracking_call_id);

        $this->markSubmitted($this->insertCall());
        $ambiguousId = $this->insertAction($this->insertVisit(), null, self::stranded());

        $this->runMigrationBackfill();
        self::assertNull($this->row($ambiguousId)->call_tracking_call_id);
    }

    private function sweep(): void
    {
        $this->app->make(CleanupStaleCallTrackingActionsUseCase::class)->execute();
    }

    private function process(CallLeadConversionCommand $command): void
    {
        $this->app->make(ProcessCallLeadConversionUseCase::class)->execute(
            $command->visitId->value,
            $command->actionId->value,
            $command->callerPhone->value,
            $command->platform,
        );
    }

    private function processCatching(CallLeadConversionCommand $command): ?Throwable
    {
        try {
            $this->process($command);
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }

    private function processAction(string $visitId, string $actionId): void
    {
        $this->app->make(ProcessCallLeadConversionUseCase::class)
            ->execute($visitId, $actionId, self::CALLER_PHONE, AdPlatform::Google);
    }

    private function processActionCatching(string $visitId, string $actionId): void
    {
        try {
            $this->processAction($visitId, $actionId);
        } catch (ExternalServiceUnavailableException|RuntimeException) {
            // The queue would retry; the test asserts the row the attempt leaves behind.
        }
    }

    private function runMigrationBackfill(): void
    {
        /** @var Migration&object{up: callable(): void} $migration */
        $migration = require \base_path(self::MIGRATION);
        $queries = \array_column(DB::pretend(static fn() => $migration->up()), 'query');
        $backfills = \array_values(\array_filter(
            $queries,
            static fn(string $query): bool => \str_starts_with($query, 'UPDATE'),
        ));

        self::assertCount(1, $backfills);
        DB::statement($backfills[0]);
    }

    /**
     * @return list<CallLeadConversionCommand>
     */
    private function commandsFor(string $actionId): array
    {
        return \array_values(\array_filter(
            $this->dispatcher->commands,
            static fn(CallLeadConversionCommand $command): bool => $command->actionId->value === $actionId,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private static function stranded(): array
    {
        return [
            'status' => 'processing',
            'attempts' => 1,
            'claim_token' => Str::uuid()->toString(),
            'created_at' => DB::raw("now() - interval '1 hour'"),
            'processing_started_at' => DB::raw("now() - interval '7 minutes'"),
        ];
    }

    private function insertVisit(): string
    {
        $id = Str::uuid()->toString();

        DB::table('customer_service.call_tracking_visits')->insert([
            'id' => $id,
            'gclid' => self::GCLID,
            'marketing_consent_granted' => true,
            'tracking_number_shown' => self::TRACKING_NUMBER,
            'ip_address' => '127.0.0.1',
            'created_at' => DB::raw("now() - interval '2 hours'"),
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
            'created_at' => DB::raw("now() - interval '1 hour'"),
        ]);

        return $id;
    }

    private function markSubmitted(string $callId): void
    {
        DB::table('marketing.potential_conversion_annotations')->insert([
            'source_id' => $callId,
            'is_potential_quote' => false,
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function insertAction(string $visitId, ?string $callId, array $overrides = []): string
    {
        $id = Str::uuid()->toString();

        DB::table(self::TABLE)->insert([
            'id' => $id,
            'call_tracking_visit_id' => $visitId,
            'call_tracking_call_id' => $callId,
            'ad_platform' => 'google',
            'status' => 'pending',
            'attempts' => 0,
            ...$overrides,
        ]);

        return $id;
    }

    private function row(string $id): stdClass
    {
        $row = DB::table(self::TABLE)->where('id', $id)->first();
        self::assertInstanceOf(stdClass::class, $row);

        return $row;
    }
}
