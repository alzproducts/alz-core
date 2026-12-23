<?php

declare(strict_types=1);

namespace App\Application\ClaimedActions\Services;

use App\Application\Contracts\ClaimedActionRepositoryInterface;
use App\Application\Contracts\RecoverableActionInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Closure;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

/**
 * Dispatches again each action whose worker died holding its claim, or whose job never arrived.
 */
final readonly class StaleActionSweeperService
{
    private const int LEASE_SECONDS = 360;

    private const int OVERDUE_SECONDS = 600;

    public function __construct(
        private LoggerInterface $logger,
    ) {}

    /**
     * @template T of RecoverableActionInterface
     *
     * @param ClaimedActionRepositoryInterface<T> $repository
     * @param string $label Names the kind of action in log messages, such as "contact action"
     * @param Closure(T): ?string $dispatch Returns why the action can never be dispatched, or null once it was
     *
     * @param-immediately-invoked-callable $dispatch
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function sweep(ClaimedActionRepositoryInterface $repository, string $label, Closure $dispatch): void
    {
        $releasedCount = $this->releaseExpiredLeases($repository, $label, $dispatch);
        $overdueCount = $this->redispatchOverduePending($repository, $label, $dispatch);

        $this->logger->info("Completed stale {$label} sweep", [
            'released_count' => $releasedCount,
            'overdue_count' => $overdueCount,
        ]);
    }

    /**
     * @template T of RecoverableActionInterface
     *
     * @param ClaimedActionRepositoryInterface<T> $repository
     * @param Closure(T): ?string $dispatch
     *
     * @param-immediately-invoked-callable $dispatch
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function releaseExpiredLeases(ClaimedActionRepositoryInterface $repository, string $label, Closure $dispatch): int
    {
        $claimedBefore = new DateTimeImmutable()->modify(\sprintf('-%d seconds', self::LEASE_SECONDS));

        return $this->recoverEach(
            $repository->findExpiredLeases($claimedBefore),
            $label,
            function (RecoverableActionInterface $action) use ($repository, $label, $dispatch, $claimedBefore): bool {
                if (! $repository->releaseExpiredLease($action->actionId, $claimedBefore)) {
                    return false;
                }

                $this->logger->warning("Released expired {$label} lease", $action->logContext());
                $this->dispatchOrFail($repository, $label, $dispatch, $action);

                return true;
            },
        );
    }

    /**
     * @template T of RecoverableActionInterface
     *
     * @param ClaimedActionRepositoryInterface<T> $repository
     * @param Closure(T): ?string $dispatch
     *
     * @param-immediately-invoked-callable $dispatch
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function redispatchOverduePending(ClaimedActionRepositoryInterface $repository, string $label, Closure $dispatch): int
    {
        $dueBefore = new DateTimeImmutable()->modify(\sprintf('-%d seconds', self::OVERDUE_SECONDS));

        return $this->recoverEach(
            $repository->findOverduePending($dueBefore),
            $label,
            function (RecoverableActionInterface $action) use ($repository, $label, $dispatch, $dueBefore): bool {
                if (! $repository->deferOverduePending($action->actionId, $dueBefore)) {
                    return false;
                }

                $this->logger->warning("Re-dispatching overdue pending {$label}", $action->logContext());
                $this->dispatchOrFail($repository, $label, $dispatch, $action);

                return true;
            },
        );
    }

    /**
     * @template T of RecoverableActionInterface
     *
     * @param list<T> $actions
     * @param Closure(T): bool $recover Returns false when another worker moved the action first
     *
     * @param-immediately-invoked-callable $recover
     *
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function recoverEach(array $actions, string $label, Closure $recover): int
    {
        $count = 0;

        foreach ($actions as $action) {
            try {
                $count += $recover($action) ? 1 : 0;
            } catch (DatabaseOperationFailedException $e) {
                $this->logger->error("Failed to recover stale {$label}", [...$action->logContext(), 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }

    /**
     * @template T of RecoverableActionInterface
     *
     * @param ClaimedActionRepositoryInterface<T> $repository
     * @param Closure(T): ?string $dispatch
     * @param T $action
     *
     * @param-immediately-invoked-callable $dispatch
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function dispatchOrFail(
        ClaimedActionRepositoryInterface $repository,
        string $label,
        Closure $dispatch,
        RecoverableActionInterface $action,
    ): void {
        $undispatchable = $dispatch($action);
        if ($undispatchable === null) {
            return;
        }

        $this->logger->error("Cannot rebuild {$label} command from its row — failing it", [
            ...$action->logContext(),
            'reason' => $undispatchable,
        ]);

        $repository->failUnclaimed($action->actionId, $undispatchable);
    }
}
