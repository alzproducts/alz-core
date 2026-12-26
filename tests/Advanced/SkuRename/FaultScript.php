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

    private int $faultsMet = 0;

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

        $failure = match ($fault) {
            CallFault::Refused => $system->refusal(),
            CallFault::NotFound => $system->notFound(),
            CallFault::LoginExpired => $system->expiredLogin(),
            CallFault::UnreadableAnswer => $system->unreadableAnswer(),
            CallFault::Unavailable => $system->noAnswer(),
            CallFault::WorkerDiesBefore => new WorkerDiedError(),
            CallFault::None, CallFault::ReplyLost, CallFault::WorkerDiesAfter => null,
        };

        if ($failure !== null) {
            throw $failure;
        }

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
     * @param Closure(): void $alert
     */
    public function duringAlert(Closure $alert): void
    {
        $fault = $this->next('manager alert');

        match ($fault) {
            CallFault::None, CallFault::ReplyLost, CallFault::WorkerDiesAfter => $alert(),
            CallFault::WorkerDiesBefore => throw new WorkerDiedError(),
            CallFault::Refused,
            CallFault::NotFound,
            CallFault::LoginExpired,
            CallFault::UnreadableAnswer,
            CallFault::Unavailable => throw new AlertNotQueuedException(),
        };

        if ($fault === CallFault::ReplyLost) {
            throw new AlertNotQueuedException();
        }
        self::dieIf($fault === CallFault::WorkerDiesAfter);
    }

    public function faultsMet(): int
    {
        return $this->faultsMet;
    }

    public function describe(): string
    {
        return \implode(' | ', $this->calls);
    }

    private function next(string $call): CallFault
    {
        $fault = \array_shift($this->faults) ?? CallFault::None;
        $this->faultsMet += $fault === CallFault::None ? 0 : 1;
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
