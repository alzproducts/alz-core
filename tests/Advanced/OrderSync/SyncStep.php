<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

final readonly class SyncStep
{
    /**
     * @param non-empty-list<int> $references    the orders the step is about
     * @param non-empty-list<int> $affected      the orders of a failing post that the failure hits; the others post normally
     * @param int                 $failsAtCall   counts the run's QuickBooks and database calls from 1; 0 for no failure
     * @param int                 $interruptedAt counts two moments per QuickBooks call from 1, before and after it takes effect; 0 for none
     * @param int                 $interruptedBy how many of the next steps happen at that moment
     */
    public function __construct(
        public StepAction $action,
        public array $references,
        public WorkerFailure $failure,
        public int $failsAtCall,
        public array $affected,
        public int $interruptedAt,
        public int $interruptedBy,
    ) {}

    public static function cleanForcedRun(): self
    {
        return new self(StepAction::ForcedRun, SourceOrders::REFERENCES, WorkerFailure::Unavailable, 0, SourceOrders::REFERENCES, 0, 0);
    }

    public function describe(): string
    {
        $text = $this->action->value . ' (' . \implode(', ', $this->references) . ')';
        if ($this->failsAtCall > 0) {
            $text .= "; at call {$this->failsAtCall} {$this->failure->value} (" . \implode(', ', $this->affected) . ')';
        }

        return $this->interruptedAt > 0 ? "{$text}; at moment {$this->interruptedAt} the next {$this->interruptedBy} happen" : $text;
    }
}
