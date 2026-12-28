<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

/**
 * A waiting check of the product's sale.
 */
final readonly class QueuedJob
{
    /** The job's own $tries. */
    private const int TRIES = 4;

    public function __construct(
        private int $failures = 0,
    ) {}

    public function afterFailure(): ?self
    {
        return $this->failures + 1 < self::TRIES ? new self($this->failures + 1) : null;
    }
}
