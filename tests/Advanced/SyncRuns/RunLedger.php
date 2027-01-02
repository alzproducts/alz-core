<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncRunStatus;
use App\Application\QuickBooks\OrderSync\Enums\SyncOutcome;

/**
 * What one run must show, worked out from the history and COR-312's decisions.
 */
final class RunLedger
{
    /** How many of the run's jobs, or its request, are under way now. */
    public int $working = 0;

    public int $candidates;

    public bool $hasFailedJob = false;

    /** Whether the save of a job's failed() handler failed, which COR-312/D15 only logs: such a run stays open. */
    public bool $hasLostEnd = false;

    /** Whether every order reached a final outcome that a finished job saved. COR-312 does not say how to count the others. */
    public bool $countsAreKnown = true;

    /** @var array<value-of<SyncOutcome>, int> the most orders that can have each final outcome */
    public private(set) array $counts = ['synced' => 0, 'already_synced' => 0, 'skipped' => 0, 'failed' => 0, 'not_attempted' => 0];

    public function __construct(int $candidates)
    {
        $this->candidates = $candidates;
    }

    public function failUncounted(): void
    {
        $this->hasFailedJob = true;
        $this->countsAreKnown = false;
    }

    public function attempt(OrderChunkRunDTO $run, RunStep $step): void
    {
        if ($step->chunkFate === ChunkFate::TokenIsRejected) {
            $this->failUncounted();
        }

        foreach ($step->chunkFate === ChunkFate::NoFreeSlot || $step->chunkFate === ChunkFate::TokenIsRejected ? [] : $step->fatesOf($run) as $fate) {
            $outcome = self::finalOutcome($fate, $step->chunkFate, $run->isLastAttempt());
            if ($outcome !== null) {
                ++$this->counts[$outcome->value];
            }
            $this->hasFailedJob = $this->hasFailedJob || ($run->isLastAttempt() && self::staysUnfinished($fate, $step->chunkFate));
        }
    }

    /**
     * @return string|null how the run's row breaks the rule
     */
    public function brokenBy(RunRow $row, int $waitingJobs, string $runId): ?string
    {
        $jobsLeft = $waitingJobs + $this->working;
        $status = $this->hasFailedJob ? OrderSyncRunStatus::Failed : OrderSyncRunStatus::Completed;
        $counts = \json_encode($row->counts);
        $expected = \json_encode($this->counts);

        return match (true) {
            $row->isFinished && $jobsLeft > 0 => "{$runId} ended with {$jobsLeft} of its jobs left",
            \array_any($row->counts, fn(int $count, string $outcome): bool => $count > $this->mostOf($outcome)),
            \array_sum($row->counts) > $this->candidates => "{$runId} counts {$counts}, more than {$expected} of {$this->candidates} orders",
            $jobsLeft > 0, $this->hasLostEnd => null,
            ! $row->isFinished => "{$runId} stays open with no job left",
            $row->status !== $status => "{$runId} ended {$row->status->value}, not {$status->value}",
            ! $this->countsAreKnown => null,
            $row->counts !== $this->counts => "{$runId} ended with {$counts}, not {$expected}",
            $row->candidateCount !== $this->candidates, \array_sum($row->counts) !== $row->candidateCount => "{$runId} ended with {$counts} for {$row->candidateCount} candidates",
            default => null,
        };
    }

    private function mostOf(string $outcome): int
    {
        $isUndecided = ! $this->countsAreKnown && \in_array($outcome, ['failed', 'not_attempted'], true);

        return $isUndecided ? $this->candidates : $this->counts[$outcome] ?? 0;
    }

    /**
     * @return SyncOutcome|null null for an order that a later attempt takes on
     */
    private static function finalOutcome(OrderFate $fate, ChunkFate $chunk, bool $lastAttempt): ?SyncOutcome
    {
        return match (true) {
            self::staysUnfinished($fate, $chunk) => $lastAttempt ? SyncOutcome::NotAttempted : null,
            // COR-365: an order QuickBooks was down for is tried again, and recorded failed at the last attempt.
            $fate === OrderFate::Posts && $chunk === ChunkFate::QuickBooksIsDown => $lastAttempt ? SyncOutcome::Failed : null,
            default => $fate->outcome(),
        };
    }

    private static function staysUnfinished(OrderFate $fate, ChunkFate $chunk): bool
    {
        return $chunk === ChunkFate::TokenServiceIsDown || ($chunk === ChunkFate::RunsOutOfTime && $fate === OrderFate::Posts);
    }
}
