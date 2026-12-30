<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use Closure;

/**
 * Makes the calls of the run under way go wrong as its history says, each kind of call at its first use, its second or both.
 */
final class RunFaults
{
    /** Whether a call went wrong in the run under way. */
    public private(set) bool $met = false;

    /** @var array<string, int> call => how often the run under way used it */
    private array $uses = [];

    /** @var array<string, string> use of a call => fault */
    private array $faults = [];

    public static function isUseOf(string $use, UploadCall $call): bool
    {
        return \str_starts_with($use, "{$call->value},");
    }

    /**
     * @param array<string, string> $faults use of a call => fault
     */
    public function startRun(array $faults): void
    {
        $this->faults = $faults;
        $this->uses = [];
        $this->met = false;
    }

    public static function use(UploadCall $call, int $time): string
    {
        return "{$call->value}, time {$time}";
    }

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $carryOut
     *
     * @param Closure(): T $carryOut
     *
     * @return T
     */
    public function during(UploadCall $call, Closure $carryOut): mixed
    {
        $time = $this->uses[$call->value] = ($this->uses[$call->value] ?? 0) + 1;
        $fault = CallFault::tryFrom($this->faults[self::use($call, $time)] ?? '');

        if ($fault === null) {
            return $carryOut();
        }

        $this->met = true;
        if ($fault->carriesOutTheCall()) {
            $carryOut();
        }

        throw $call->failure($fault);
    }
}
