<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use Closure;

/**
 * One run of the use case: counts its calls, fails at the chosen one and is interrupted at the chosen moment.
 */
final class SimulatedWorker
{
    private int $calls = 0;

    private int $moments = 0;

    private bool $dead = false;

    /**
     * @param Closure(): void $interruption
     */
    public function __construct(
        public readonly SyncStep $step,
        private readonly Closure $interruption,
    ) {}

    public function startCall(): ?WorkerFailure
    {
        if ($this->dead) {
            throw new WorkerDiedError();
        }

        return ++$this->calls === $this->step->failsAtCall ? $this->step->failure : null;
    }

    public function die(): never
    {
        $this->dead = true;

        throw new WorkerDiedError();
    }

    public function interruptibleMoment(): void
    {
        if (++$this->moments === $this->step->interruptedAt) {
            ($this->interruption)();
        }
    }
}
