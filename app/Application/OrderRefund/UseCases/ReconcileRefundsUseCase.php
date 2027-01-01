<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\OrderRefundDispatcherInterface;
use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\Contracts\OrderRefund\UnfinishedRefundQueryRepositoryInterface;
use App\Application\OrderRefund\Services\RefundProgressService;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Shared\ValueObjects\Deadline;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

/**
 * Picks up refunds whose job was lost, and those due for their next look.
 */
final readonly class ReconcileRefundsUseCase
{
    private const int QUEUED_IDLE_SECONDS = 60;

    /** Longer than the sending job can live, so the refund's own worker is certainly gone. */
    private const int SENDING_STUCK_SECONDS = 300;

    /** Longer than a step's whole retry window. */
    private const int STEPS_IDLE_SECONDS = 18000;

    public function __construct(
        private UnfinishedRefundQueryRepositoryInterface $unfinished,
        private StaffRefundRepositoryInterface $refunds,
        private OrderRefundDispatcherInterface $dispatcher,
        private RefundProgressService $progress,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function execute(DateTimeImmutable $now): void
    {
        $this->logger->info('Reconciling unfinished refunds');

        $stuck = $this->recordStuckAsUnconfirmed($now);

        $looks = $this->unfinished->dueForLook($now);
        \array_walk($looks, fn(string $id) => $this->dispatcher->dispatchLook($id));

        $queued = $this->unfinished->queuedUntouchedSince(Deadline::before($now, self::QUEUED_IDLE_SECONDS)->at);
        \array_walk($queued, fn(string $id) => $this->dispatcher->dispatchSend($id));

        $idle = $this->unfinished->stepsUntouchedSince(Deadline::before($now, self::STEPS_IDLE_SECONDS)->at);
        foreach ($idle as $id) {
            $this->progress->continue($id);
        }

        $this->logger->info('Unfinished refunds reconciled', ['stuck' => $stuck, 'looks' => \count($looks), 'queued' => \count($queued), 'idle' => \count($idle)]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    private function recordStuckAsUnconfirmed(DateTimeImmutable $now): int
    {
        $stuck = $this->unfinished->sendingSince(Deadline::before($now, self::SENDING_STUCK_SECONDS)->at);
        foreach ($stuck as $id) {
            $this->refunds->markUnconfirmed($id, $now);
        }

        return \count($stuck);
    }
}
