<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncRunCountsDTO;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\RequestedOrderSyncRunDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncRunStatus;

/**
 * One row of the run table, which each method changes in one atomic update. A finished run never changes.
 *
 * @phpstan-type RunCounts array{synced: int, already_synced: int, skipped: int, failed: int, not_attempted: int}
 */
final class RunRow
{
    public private(set) OrderSyncRunStatus $status = OrderSyncRunStatus::Queued;

    public private(set) int $candidateCount;

    public private(set) bool $isFinished = false;

    /** @var RunCounts */
    public private(set) array $counts = ['synced' => 0, 'already_synced' => 0, 'skipped' => 0, 'failed' => 0, 'not_attempted' => 0];

    private int $openJobs = 0;

    private bool $jobFailed = false;

    public function __construct(private readonly RequestedOrderSyncRunDTO $requested)
    {
        $this->candidateCount = $requested->candidateCount;
    }

    public function start(): void
    {
        if ($this->status === OrderSyncRunStatus::Queued) {
            $this->status = OrderSyncRunStatus::Running;
        }
    }

    public function changeOpenJobs(int $by): void
    {
        $this->openJobs += $this->isFinished ? 0 : $by;
    }

    public function addCounts(OrderSyncRunCountsDTO $counts, bool $failed): void
    {
        if ($this->isFinished) {
            return;
        }

        $this->counts['synced'] += $counts->synced;
        $this->counts['already_synced'] += $counts->alreadySynced;
        $this->counts['skipped'] += $counts->skipped;
        $this->counts['failed'] += $counts->failed;
        $this->counts['not_attempted'] += $counts->notAttempted;
        $this->jobFailed = $this->jobFailed || $failed;
    }

    public function endJob(OrderSyncRunCountsDTO $counts, bool $failed): void
    {
        if ($this->isFinished) {
            return;
        }

        $this->addCounts($counts, $failed);
        if (--$this->openJobs <= 0) {
            $this->finish();
        }
    }

    public function endRangeJob(int $candidateCount): void
    {
        $this->candidateCount = $this->isFinished ? $this->candidateCount : $candidateCount;
        $this->endJob(OrderSyncRunCountsDTO::zero(), false);
    }

    public function failRequest(): void
    {
        $this->jobFailed = true;
        $this->finish();
    }

    public function toDomain(): OrderSyncRunDTO
    {
        $counts = $this->counts;

        return new OrderSyncRunDTO(
            $this->requested->id,
            $this->requested->trigger,
            $this->requested->forceRetry,
            $this->requested->range,
            $this->requested->references,
            $this->status,
            $this->candidateCount,
            new OrderSyncRunCountsDTO($counts['synced'], $counts['already_synced'], $counts['skipped'], $counts['failed'], $counts['not_attempted']),
            $this->requested->requestedAt,
            null,
            null,
        );
    }

    private function finish(): void
    {
        $this->isFinished = true;
        $this->status = $this->jobFailed ? OrderSyncRunStatus::Failed : OrderSyncRunStatus::Completed;
    }
}
