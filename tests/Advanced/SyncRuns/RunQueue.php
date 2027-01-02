<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

final class RunQueue
{
    /** @var list<WaitingJob> */
    private array $waiting = [];

    public function add(WaitingJob $job): void
    {
        $this->waiting[] = $job;
    }

    /**
     * Any waiting job can come next: delays put them in any order.
     */
    public function take(int $backFromNewest): ?WaitingJob
    {
        if ($this->waiting === []) {
            return null;
        }

        $place = \count($this->waiting) - 1 - $backFromNewest % \count($this->waiting);

        return \array_splice($this->waiting, $place, 1)[0] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->waiting === [];
    }

    public function jobsOf(string $runId): int
    {
        return \count(\array_filter($this->waiting, static fn(WaitingJob $job): bool => ! $job->isSettled && $job->runId() === $runId));
    }
}
