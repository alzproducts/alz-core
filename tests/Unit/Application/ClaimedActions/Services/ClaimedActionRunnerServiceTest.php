<?php

declare(strict_types=1);

namespace Tests\Unit\Application\ClaimedActions\Services;

use App\Application\ClaimedActions\DTOs\FinishedWorkDTO;
use App\Application\ClaimedActions\Params\ClaimedActionParams;
use App\Application\ClaimedActions\Services\ClaimedActionRunnerService;
use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Contracts\ClaimedActionRepositoryInterface;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\ValueObjects\ActionAttempts;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Conversion\Exceptions\UnsupportedConversionTypeException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use Closure;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;
use Throwable;

#[CoversClass(ClaimedActionRunnerService::class)]
final class ClaimedActionRunnerServiceTest extends TestCase
{
    private const string ACTION_ID = '22222222-2222-4222-8222-222222222222';

    private const string TOKEN = '33333333-3333-4333-8333-333333333333';

    private const array CONTEXT = ['action_id' => self::ACTION_ID];

    private ClaimedActionRepositoryInterface&MockInterface $repository;

    private LoggerInterface&MockInterface $logger;

    private ClaimedActionRunnerService $runner;

    /** @var list<string> */
    private array $causes = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(ClaimedActionRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();
        $this->runner = new ClaimedActionRunnerService($this->logger);
    }

    #[Test]
    public function an_action_it_cannot_claim_is_skipped_without_doing_the_work(): void
    {
        $this->repository->expects('claim')->with(self::ACTION_ID)->andReturnNull();

        $this->perform(self::unreachableWork());

        self::assertSame([], $this->causes);
    }

    #[Test]
    public function an_action_past_the_attempt_limit_fails_without_doing_the_work(): void
    {
        $this->expectClaim(ActionAttempts::LIMIT + 1);
        $this->expectFailClaim('Attempt limit exceeded');

        $this->perform(self::unreachableWork());

        self::assertSame(['Attempt limit exceeded'], $this->causes);
    }

    #[Test]
    public function finished_work_completes_the_claim_before_the_follow_up_runs(): void
    {
        $order = [];
        $claim = $this->expectClaim();
        $this->repository->expects('completeClaim')
            ->with(self::ACTION_ID, self::TOKEN, 'vendor-7')
            ->andReturnUsing(static function () use (&$order): ClaimedWrite {
                $order[] = 'completed';

                return ClaimedWrite::Written;
            });

        $this->perform(static function (ActionClaimDTO $given) use ($claim, &$order): FinishedWorkDTO {
            self::assertSame($claim, $given);
            $order[] = 'worked';

            return new FinishedWorkDTO('vendor-7', static function () use (&$order): void {
                $order[] = 'followed up';
            });
        });

        self::assertSame(['worked', 'completed', 'followed up'], $order);
        self::assertSame([], $this->causes);
    }

    #[Test]
    public function a_claim_lost_during_the_work_skips_the_follow_up(): void
    {
        $this->expectClaim();
        $this->repository->expects('completeClaim')->andReturn(ClaimedWrite::ClaimLost);
        $this->expectClaimLostWarning();

        $this->perform(static fn(): FinishedWorkDTO => new FinishedWorkDTO(
            onCompleted: static fn(): never => self::fail('The follow-up must not run'),
        ));
    }

    /**
     * @return iterable<string, array{int, ?int, int}>
     */
    public static function retryDelays(): iterable
    {
        yield 'the schedule when the vendor names no wait' => [2, null, 300];
        yield 'the wait the vendor names' => [2, 120, 120];
    }

    #[Test]
    #[DataProvider('retryDelays')]
    public function a_transient_failure_returns_the_action_to_pending_and_tells_the_queue_the_delay(
        int $attempts,
        ?int $retryAfter,
        int $expectedDelay,
    ): void {
        $outage = new ExternalServiceUnavailableException('Google Ads', $retryAfter);
        $this->expectClaim($attempts);
        $this->repository->expects('returnToPending')
            ->with(self::ACTION_ID, self::TOKEN, $expectedDelay)
            ->andReturn(ClaimedWrite::Written);

        try {
            $this->perform(static fn(): never => throw $outage);
            self::fail('Expected ExternalServiceUnavailableException');
        } catch (ExternalServiceUnavailableException $e) {
            self::assertSame($expectedDelay, $e->retryAfter);
            self::assertSame('Google Ads', $e->serviceName);
            self::assertSame($outage, $e->getPrevious());
        }

        self::assertSame([], $this->causes);
    }

    #[Test]
    public function a_transient_failure_is_swallowed_when_the_claim_was_lost(): void
    {
        $this->expectClaim();
        $this->repository->expects('returnToPending')->andReturn(ClaimedWrite::ClaimLost);
        $this->expectClaimLostWarning();

        $this->perform(static fn(): never => throw new ExternalServiceUnavailableException('Google Ads'));
    }

    #[Test]
    public function a_transient_failure_of_the_last_attempt_fails_the_action_quietly(): void
    {
        $this->expectClaim(ActionAttempts::LIMIT);
        $this->expectFailClaim('Retries exhausted: External service unavailable');

        $this->perform(static fn(): never => throw new ExternalServiceUnavailableException('Google Ads', 120));

        self::assertSame(['External service unavailable'], $this->causes);
    }

    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function permanentFailures(): iterable
    {
        yield 'vendor rejection' => [new InvalidApiRequestException('Google Ads')];
        yield 'missing data' => [new InsufficientDataException('ContactSubmission', 'a click ID')];
        yield 'unsupported conversion' => [new UnsupportedConversionTypeException(ConversionType::QuoteIssued, 'bing')];
    }

    #[Test]
    #[DataProvider('permanentFailures')]
    public function a_permanent_failure_fails_the_action_and_is_rethrown(Throwable $failure): void
    {
        $this->expectClaim();
        $this->expectFailClaim($failure->getMessage());

        try {
            $this->perform(static fn(): never => throw $failure);
            self::fail('Expected the failure to be rethrown');
        } catch (Throwable $e) {
            self::assertSame($failure, $e);
        }

        self::assertSame([$failure->getMessage()], $this->causes);
    }

    #[Test]
    public function a_permanent_failure_is_swallowed_when_the_claim_was_lost(): void
    {
        $this->expectClaim();
        $this->repository->expects('failClaim')->andReturn(ClaimedWrite::ClaimLost);
        $this->expectClaimLostWarning();
        $this->logger->shouldNotReceive('error');

        $this->perform(static fn(): never => throw new InvalidApiRequestException('Google Ads'));

        self::assertSame([], $this->causes);
    }

    #[Test]
    public function an_unexpected_throwable_keeps_the_claim_for_the_sweep(): void
    {
        $crash = new RuntimeException('boom');
        $this->expectClaim();
        $this->repository->shouldNotReceive('failClaim');
        $this->repository->shouldNotReceive('returnToPending');
        $this->repository->shouldNotReceive('completeClaim');

        $this->expectExceptionObject($crash);

        $this->perform(static fn(): never => throw $crash);
    }

    private function perform(Closure $work): void
    {
        $this->runner->run(
            new ClaimedActionParams(
                $this->repository,
                self::ACTION_ID,
                'Lead conversion',
                self::CONTEXT,
                function (string $cause): void {
                    $this->causes[] = $cause;
                },
            ),
            $work,
        );
    }

    private static function unreachableWork(): Closure
    {
        return static fn(): never => self::fail('The work must not run');
    }

    private function expectClaim(int $attempts = 1): ActionClaimDTO
    {
        $claim = new ActionClaimDTO(
            token: self::TOKEN,
            attempts: $attempts,
            externalId: null,
            createdAt: new DateTimeImmutable('2026-05-16 10:30:00+00:00'),
        );
        $this->repository->expects('claim')->with(self::ACTION_ID)->andReturn($claim);

        return $claim;
    }

    private function expectFailClaim(string $message): void
    {
        $this->repository->expects('failClaim')
            ->with(self::ACTION_ID, self::TOKEN, $message)
            ->andReturn(ClaimedWrite::Written);
        $this->logger->expects('error')
            ->with('Lead conversion permanently failed', [...self::CONTEXT, 'exception' => $message]);
    }

    private function expectClaimLostWarning(): void
    {
        $this->logger->expects('warning')->with('Lead conversion action claim lost — write skipped', self::CONTEXT);
    }
}
