<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use Closure;

/**
 * Makes the calls of the run under way go wrong as its history says: each kind of call at most once, at its first use.
 */
final class RunFaults
{
    /** Whether a call went wrong in the run under way. */
    public private(set) bool $met = false;

    /** @var array<string, string> call => fault */
    private array $faults = [];

    /**
     * @param array<string, string> $faults call => fault
     */
    public function startRun(array $faults): void
    {
        $this->faults = $faults;
        $this->met = false;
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
        $fault = CallFault::tryFrom($this->faults[$call->value] ?? '');
        unset($this->faults[$call->value]);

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
