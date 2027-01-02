<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use Closure;

/**
 * One process at work on a run: counts its calls to the run table and the queue, is stopped at the chosen one and is overtaken
 * by the next step before the chosen one.
 */
final class RunWorker
{
    public private(set) bool $wasStopped = false;

    public private(set) bool $isDead = false;

    /** Whether the worker died once its own job had ended or had handed over to the copy that waits for a slot. */
    public private(set) bool $hasSettledJob = false;

    private int $calls = 0;

    /**
     * @param Closure(): void                  $interruption
     * @param Closure(RunCall, CallStop): bool $isLeftOut    whether a known bug breaks the rule when this call is stopped so
     */
    public function __construct(
        private readonly CallStop $stop,
        private readonly int $stoppedAt,
        private readonly int $interruptedAt,
        private readonly Closure $interruption,
        private readonly Closure $isLeftOut,
    ) {}

    /**
     * @param-immediately-invoked-callable $effect
     *
     * @param Closure(): void $effect
     */
    public function call(RunCall $call, Closure $effect): void
    {
        if ($this->isDead) {
            throw new WorkerDiedError($call->value);
        }

        if (++$this->calls === $this->interruptedAt) {
            ($this->interruption)();
        }

        $stop = $this->calls === $this->stoppedAt ? $this->stop : CallStop::None;
        $stop = ($this->isLeftOut)($call, $stop) ? CallStop::None : $stop;
        $this->wasStopped = $this->wasStopped || $stop !== CallStop::None;
        $this->isDead = $stop === CallStop::DiesBefore || $stop === CallStop::DiesAfter;
        $this->hasSettledJob = $stop === CallStop::DiesAfter && $call->settlesTheJob();
        if ($stop === CallStop::None || $stop === CallStop::DiesAfter) {
            $effect();
        }

        if ($stop !== CallStop::None) {
            throw $this->isDead ? new WorkerDiedError($call->value) : new DatabaseOperationFailedException($call->value, 'planned failure');
        }
    }
}
