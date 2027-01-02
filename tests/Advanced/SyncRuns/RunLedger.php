<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncRunStatus;
use App\Application\QuickBooks\OrderSync\Enums\SyncOutcome;

/**
 * What one run must show, worked out from the history and the decisions behind the rule in SyncRunProperties.
 *
 * @phpstan-import-type RunCounts from RunRow
 */
final class RunLedger
{
    /** How many of the run's jobs, or its request, are under way now. */
    public private(set) int $working = 0;

    public private(set) int $candidates;

    public private(set) bool $hasFailedJob = false;

    /** Whether the save of a job's failed() handler failed, which is only logged by decision: such a run stays open. */
    public private(set) bool $hasLostEnd = false;

    /** Whether every order reached a final outcome that a finished job saved. A job that died or whose save failed leaves the others open. */
    public private(set) bool $countsAreKnown = true;

    /** @var RunCounts the most orders that can have each final outcome */
    public private(set) array $counts = ['synced' => 0, 'already_synced' => 0, 'skipped' => 0, 'failed' => 0, 'not_attempted' => 0];

    public function __construct(int $candidates)
    {
        $this->candidates = $candidates;
    }

    public function addWorking(int $jobs): void
    {
        $this->working += $jobs;
    }

    public function addCandidates(int $orders): void
    {
        $this->candidates += $orders;
    }

    public function loseEnd(): void
    {
        $this->hasLostEnd = true;
    }

    public function failUncounted(): void
    {
        $this->hasFailedJob = true;
        $this->countsAreKnown = false;
    }

    public function attempt(OrderChunkRunDTO $run, RunStep $step): void
    {
        if ($step->chunkFate === ChunkFate::NoFreeSlot) {
            return;
        }

        if ($step->chunkFate === ChunkFate::TokenIsRejected) {
            $this->hasFailedJob = true;
            $this->counts['not_attempted'] += \count($run->chunk->references);
            $this->countsAreKnown = $this->countsAreKnown && ! KnownBugs::leavesOrdersUncounted($step->chunkFate);

            return;
        }

        foreach ($step->fatesOf($run) as $fate) {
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
            // intentional: an order QuickBooks was down for is tried again, and recorded failed at the last attempt.
            $fate === OrderFate::Posts && $chunk === ChunkFate::QuickBooksIsDown => $lastAttempt ? SyncOutcome::Failed : null,
            default => $fate->outcome(),
        };
    }

    private static function staysUnfinished(OrderFate $fate, ChunkFate $chunk): bool
    {
        return $chunk === ChunkFate::TokenServiceIsDown || ($chunk === ChunkFate::RunsOutOfTime && $fate === OrderFate::Posts);
    }
}
