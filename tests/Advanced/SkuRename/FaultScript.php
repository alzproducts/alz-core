<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use Closure;

/**
 * Gives each call of a history the next fault of a list, and no fault once the list has run out.
 */
final class FaultScript
{
    /** @var list<string> */
    private array $calls = [];

    /**
     * @param list<CallFault> $faults
     */
    public function __construct(private array $faults) {}

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $call
     * @param Closure(): T $call
     *
     * @return T
     */
    public function during(CalledSystem $system, string $name, Closure $call): mixed
    {
        $fault = $this->next("{$system->value} {$name}");

        match ($fault) {
            CallFault::Refused => throw $system->refusal(),
            CallFault::NotFound => throw $system->notFound(),
            CallFault::Unavailable => throw $system->noAnswer(),
            default => self::dieIf($fault === CallFault::WorkerDiesBefore),
        };

        $answer = $call();

        if ($fault === CallFault::ReplyLost) {
            throw $system->noAnswer();
        }
        self::dieIf($fault === CallFault::WorkerDiesAfter);

        return $answer;
    }

    /**
     * @param-immediately-invoked-callable $alert
     *
     * @param Closure(): void $alert which a dead worker alone can stop
     */
    public function duringAlert(Closure $alert): void
    {
        $fault = $this->next('manager alert');

        self::dieIf($fault === CallFault::WorkerDiesBefore);
        $alert();
        self::dieIf($fault === CallFault::WorkerDiesAfter);
    }

    public function describe(): string
    {
        return \implode(' | ', $this->calls);
    }

    private function next(string $call): CallFault
    {
        $fault = \array_shift($this->faults) ?? CallFault::None;
        $this->calls[] = $fault === CallFault::None ? $call : "{$call}: {$fault->name}";

        return $fault;
    }

    private static function dieIf(bool $dies): void
    {
        if ($dies) {
            throw new WorkerDiedError();
        }
    }
}
