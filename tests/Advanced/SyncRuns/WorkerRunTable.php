<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\Contracts\QuickBooks\OrderSyncRunRepositoryInterface;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncRunCountsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\RequestedOrderSyncRunDTO;
use Override;

/**
 * The run table as one worker writes to it.
 */
final readonly class WorkerRunTable implements OrderSyncRunRepositoryInterface
{
    public function __construct(
        private RunWorker $worker,
        private RunTable $table,
    ) {}

    #[Override]
    public function record(RequestedOrderSyncRunDTO $run): void
    {
        $this->worker->call(RunCall::RecordRun, fn() => $this->table->add($run));
    }

    #[Override]
    public function addOpenJob(?string $runId): void
    {
        $this->worker->call(RunCall::AddOpenJob, fn() => $this->table->find($runId)?->changeOpenJobs(1));
    }

    #[Override]
    public function removeOpenJob(?string $runId): void
    {
        $this->worker->call(RunCall::RemoveOpenJob, fn() => $this->table->find($runId)?->changeOpenJobs(-1));
    }

    #[Override]
    public function markStarted(?string $runId): void
    {
        $this->worker->call(RunCall::MarkStarted, fn() => $this->table->find($runId)?->start());
    }

    #[Override]
    public function endJob(?string $runId, OrderSyncRunCountsDTO $counts, bool $failed): void
    {
        $this->worker->call(RunCall::EndJob, fn() => $this->table->find($runId)?->endJob($counts, $failed));
    }

    #[Override]
    public function endRangeJob(?string $runId, int $candidateCount): void
    {
        $this->worker->call(RunCall::EndRangeJob, fn() => $this->table->find($runId)?->endRangeJob($candidateCount));
    }

    #[Override]
    public function addCounts(?string $runId, OrderSyncRunCountsDTO $counts, bool $failed): void
    {
        $this->worker->call(RunCall::AddCounts, fn() => $this->table->find($runId)?->addCounts($counts, $failed));
    }

    #[Override]
    public function failRequest(string $runId): void
    {
        $this->worker->call(RunCall::FailRequest, fn() => $this->table->find($runId)?->failRequest());
    }
}
