<?php

declare(strict_types=1);

namespace Tests\Advanced\VariantSkus;

use Closure;

/**
 * Makes the calls of the attempt under way go wrong as its history says.
 *
 * @phpstan-import-type Attempt from AttemptList
 */
final class AttemptFaults
{
    /** @var list<VendorCall> the calls that went wrong in the attempt under way */
    public private(set) array $failedCalls = [];

    /** @var Attempt */
    private array $faults = [];

    /**
     * @param Attempt $faults
     */
    public function startAttempt(array $faults): void
    {
        $this->faults = $faults;
        $this->failedCalls = [];
    }

    public function of(VendorCall $call): ?CallFault
    {
        return CallFault::tryFrom($this->faults[$call->value] ?? '');
    }

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $answer
     *
     * @param Closure(): T $answer
     *
     * @return T
     */
    public function whileReading(VendorCall $call, Closure $answer): mixed
    {
        $fault = $this->meet($call);

        return $fault === null ? $answer() : throw $call->failure($fault);
    }

    /**
     * @param-immediately-invoked-callable $change
     *
     * @param Closure(): void $change
     */
    public function whileChanging(VendorCall $call, Closure $change): void
    {
        $fault = $this->meet($call);

        if ($fault === null || $fault->savesTheChange()) {
            $change();
        }

        if ($fault !== null) {
            throw $call->failure($fault);
        }
    }

    private function meet(VendorCall $call): ?CallFault
    {
        $fault = $this->of($call);

        if ($fault !== null) {
            $this->failedCalls[] = $call;
        }

        return $fault;
    }
}
