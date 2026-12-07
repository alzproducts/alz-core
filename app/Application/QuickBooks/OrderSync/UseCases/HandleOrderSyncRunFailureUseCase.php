<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\UseCases;

use App\Application\Contracts\QuickBooks\OrderSyncRunRepositoryInterface;
use App\Application\QuickBooks\OrderSync\DTOs\OrderCatchUpRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderRangeRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncRunCountsDTO;
use App\Application\QuickBooks\OrderSync\Exceptions\OrderChunkUnfinishedException;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class HandleOrderSyncRunFailureUseCase
{
    public function __construct(
        private OrderSyncRunRepositoryInterface $runs,
        private LoggerInterface $logger,
    ) {}

    public function execute(OrderRangeRunDTO|OrderChunkRunDTO|OrderCatchUpRunDTO $run, Throwable $exception): void
    {
        $this->logger->info('Handling QuickBooks order sync run failure', ['run' => $run::class, 'exception' => $exception::class]);

        if ($run instanceof OrderCatchUpRunDTO) {
            $this->logger->error('QuickBooks order catch-up run failed', ['run_id' => $run->runId, 'exception' => $exception::class]);
            $this->endFailed($run->runId);

            return;
        }
        if ($run instanceof OrderRangeRunDTO) {
            $this->rangeFailed($run, $exception);

            return;
        }

        $this->chunkFailed($run, $exception);
    }

    private function rangeFailed(OrderRangeRunDTO $run, Throwable $exception): void
    {
        $this->logger->error('QuickBooks order range run failed', [
            'run_id' => $run->runId,
            'from' => $run->range->from->format('Y-m-d'),
            'to' => $run->range->to->format('Y-m-d'),
            'force_retry' => $run->forceRetry,
            'exception' => $exception::class,
        ]);
        $this->endFailed($run->runId);
    }

    private function chunkFailed(OrderChunkRunDTO $run, Throwable $exception): void
    {
        $this->logger->error('QuickBooks order chunk failed', [
            'run_id' => $run->chunk->runId,
            'references' => $exception instanceof OrderChunkUnfinishedException ? $exception->references : $run->chunk->references,
            'attempt' => $run->attempt,
            'exception' => $exception::class,
        ]);
        $this->endFailed($run->chunk->runId);
    }

    private function endFailed(?string $runId): void
    {
        try {
            $this->runs->endJob($runId, OrderSyncRunCountsDTO::zero(), true);
        } catch (Throwable $e) {
            $this->logger->error('Ending a failed QuickBooks order sync run failed', ['run_id' => $runId, 'exception' => $e::class]);
        }
    }
}
