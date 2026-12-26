<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

final readonly class QueuedJob
{
    /** The jobs' own $tries. */
    private const int TRIES = 4;

    public function __construct(
        public SaleJob $job,
        private int $failures = 0,
    ) {}

    public function afterFailure(): ?self
    {
        return $this->failures + 1 < self::TRIES ? new self($this->job, $this->failures + 1) : null;
    }
}
