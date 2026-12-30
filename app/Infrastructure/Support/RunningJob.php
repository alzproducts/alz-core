<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use App\Domain\Shared\ValueObjects\Deadline;
use Closure;

/**
 * The queued job this process is running, shared with code that may wait on the job's behalf.
 */
final class RunningJob
{
    private ?Deadline $deadline = null;

    /**
     * @return Deadline|null when the job must end, or null when no job is running
     */
    public function deadline(): ?Deadline
    {
        return $this->deadline;
    }

    /** @param Closure(): mixed $run */
    public function runUntil(Deadline $deadline, Closure $run): void
    {
        $previous = $this->deadline;
        $this->deadline = $deadline;

        try {
            $run();
        } finally {
            $this->deadline = $previous;
        }
    }
}
