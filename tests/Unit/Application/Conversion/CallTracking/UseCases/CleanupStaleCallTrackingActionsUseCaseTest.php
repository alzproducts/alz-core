<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Conversion\CallTracking\UseCases;

use App\Application\ClaimedActions\Services\StaleActionSweeperService;
use App\Application\Contracts\Conversion\CallTracking\CallConversionDispatcherInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Conversion\CallTracking\Commands\CallLeadConversionCommand;
use App\Application\Conversion\CallTracking\DTOs\RecoverableCallActionDTO;
use App\Application\Conversion\CallTracking\UseCases\CleanupStaleCallTrackingActionsUseCase;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(CleanupStaleCallTrackingActionsUseCase::class)]
final class CleanupStaleCallTrackingActionsUseCaseTest extends TestCase
{
    private const string VISIT_ID = '11111111-1111-4111-8111-111111111111';

    private const string ACTION_ID = '22222222-2222-4222-8222-222222222222';

    private const string OTHER_ACTION_ID = '33333333-3333-4333-8333-333333333333';

    private const string CALLER_PHONE = '+447911123456';

    private CallTrackingActionRepositoryInterface&MockInterface $repository;

    private CallConversionDispatcherInterface&MockInterface $dispatcher;

    private LoggerInterface&MockInterface $logger;

    private CleanupStaleCallTrackingActionsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = Mockery::mock(CallTrackingActionRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(CallConversionDispatcherInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();
        $this->useCase = new CleanupStaleCallTrackingActionsUseCase(
            new StaleActionSweeperService($this->logger),
            $this->repository,
            $this->dispatcher,
            $this->logger,
        );
    }

    #[Test]
    public function a_lease_another_sweep_released_first_is_not_dispatched(): void
    {
        $this->repository->expects('findExpiredLeases')->andReturn([self::action(self::ACTION_ID)]);
        $this->repository->expects('releaseExpiredLease')->andReturnFalse();
        $this->repository->expects('findOverduePending')->andReturn([]);
        $this->dispatcher->shouldNotReceive('dispatchCallLeadConversion');

        $this->useCase->execute();
    }

    #[Test]
    public function an_invalid_stored_phone_fails_that_action_and_the_next_is_still_dispatched(): void
    {
        $this->repository->expects('findExpiredLeases')->andReturn([]);
        $this->repository->expects('findOverduePending')->andReturn([
            self::action(self::ACTION_ID, 'anonymous'),
            self::action(self::OTHER_ACTION_ID),
        ]);
        $this->repository->expects('deferOverduePending')->twice()->andReturnTrue();
        $this->repository->expects('failUnclaimed')
            ->with(self::ACTION_ID, 'Call action has no linked call with a valid caller phone')
            ->andReturnTrue();
        $this->expectDispatchOf(self::OTHER_ACTION_ID);

        $this->useCase->execute();
    }

    #[Test]
    public function a_failed_write_is_logged_and_the_next_action_is_still_recovered(): void
    {
        $this->repository->expects('findExpiredLeases')->andReturn([
            self::action(self::ACTION_ID),
            self::action(self::OTHER_ACTION_ID),
        ]);
        $this->repository->expects('releaseExpiredLease')->with(self::ACTION_ID, Mockery::any())
            ->andThrow(new DatabaseOperationFailedException('update', 'connection reset'));
        $this->repository->expects('releaseExpiredLease')->with(self::OTHER_ACTION_ID, Mockery::any())->andReturnTrue();
        $this->repository->expects('findOverduePending')->andReturn([]);
        $this->logger->expects('error')->with('Failed to recover stale call tracking action', Mockery::on(
            static fn(array $context): bool => $context['action_id'] === self::ACTION_ID,
        ));
        $this->expectDispatchOf(self::OTHER_ACTION_ID);

        $this->useCase->execute();
    }

    private function expectDispatchOf(string $actionId): void
    {
        $this->dispatcher->expects('dispatchCallLeadConversion')->with(Mockery::on(
            static fn(CallLeadConversionCommand $command): bool => $command->actionId->value === $actionId
                && $command->visitId->value === self::VISIT_ID
                && $command->callerPhone->value === self::CALLER_PHONE
                && $command->platform === AdPlatform::Bing,
        ));
    }

    private static function action(string $actionId, string $callerPhone = self::CALLER_PHONE): RecoverableCallActionDTO
    {
        return new RecoverableCallActionDTO($actionId, self::VISIT_ID, AdPlatform::Bing, $callerPhone);
    }
}
