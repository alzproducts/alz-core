<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\UseCases;

use App\Application\Contracts\Conversion\CallTracking\CallConversionDispatcherInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Conversion\CallTracking\Commands\CallLeadConversionCommand;
use App\Application\Conversion\CallTracking\DTOs\RecoverableCallActionDTO;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\InvalidFormatException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class CleanupStaleCallTrackingActionsUseCase
{
    private const int LEASE_SECONDS = 360;

    private const int OVERDUE_SECONDS = 600;

    public function __construct(
        private CallTrackingActionRepositoryInterface $repository,
        private CallConversionDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(): void
    {
        $this->logger->info('Sweeping stale call tracking actions');

        $now = new DateTimeImmutable();
        $releasedCount = $this->releaseExpiredLeases($now->modify(\sprintf('-%d seconds', self::LEASE_SECONDS)));
        $overdueCount = $this->redispatchOverduePending($now->modify(\sprintf('-%d seconds', self::OVERDUE_SECONDS)));

        $this->logger->info('Completed stale call tracking action sweep', [
            'released_count' => $releasedCount,
            'overdue_count' => $overdueCount,
        ]);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function releaseExpiredLeases(DateTimeImmutable $claimedBefore): int
    {
        $count = 0;
        foreach ($this->repository->findExpiredLeases($claimedBefore) as $action) {
            try {
                if ($this->repository->releaseExpiredLease($action->actionId, $claimedBefore)) {
                    $this->logger->warning('Released expired call tracking action lease', self::context($action));
                    $this->dispatch($action);
                    $count++;
                }
            } catch (DatabaseOperationFailedException $e) {
                $this->logWriteFailure($action, $e);
            }
        }

        return $count;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function redispatchOverduePending(DateTimeImmutable $dueBefore): int
    {
        $count = 0;
        foreach ($this->repository->findOverduePending($dueBefore) as $action) {
            try {
                if ($this->repository->deferOverduePending($action->actionId, $dueBefore)) {
                    $this->logger->warning('Re-dispatching overdue pending call tracking action', self::context($action));
                    $this->dispatch($action);
                    $count++;
                }
            } catch (DatabaseOperationFailedException $e) {
                $this->logWriteFailure($action, $e);
            }
        }

        return $count;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function dispatch(RecoverableCallActionDTO $action): void
    {
        try {
            $command = self::buildCommand($action);
        } catch (InsufficientDataException|InvalidFormatException) {
            $this->failUndispatchable($action);

            return;
        }

        $this->dispatcher->dispatchCallLeadConversion($command);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function failUndispatchable(RecoverableCallActionDTO $action): void
    {
        $this->logger->error('Cannot rebuild call conversion command from its row — failing it', self::context($action));

        $this->repository->failUnclaimed($action->actionId, 'Call action has no linked call with a valid caller phone');
    }

    /**
     * @throws InsufficientDataException
     * @throws InvalidFormatException
     */
    private static function buildCommand(RecoverableCallActionDTO $action): CallLeadConversionCommand
    {
        if ($action->callerPhone === null) {
            throw new InsufficientDataException('CallTrackingAction', 'a linked call to read the caller phone from');
        }

        return new CallLeadConversionCommand(
            new Uuid($action->visitId),
            new Uuid($action->actionId),
            PhoneNumberE164::from($action->callerPhone),
            $action->platform,
        );
    }

    private function logWriteFailure(RecoverableCallActionDTO $action, DatabaseOperationFailedException $e): void
    {
        $this->logger->error('Failed to recover stale call tracking action', [
            ...self::context($action),
            'error' => $e->getMessage(),
        ]);
    }

    /**
     * @return array{action_id: string, visit_id: string, platform: string}
     */
    private static function context(RecoverableCallActionDTO $action): array
    {
        return [
            'action_id' => $action->actionId,
            'visit_id' => $action->visitId,
            'platform' => $action->platform->value,
        ];
    }
}
