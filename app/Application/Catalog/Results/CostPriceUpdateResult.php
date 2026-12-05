<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

final readonly class CostPriceUpdateResult
{
    /**
     * @param int<0, max> $total
     * @param int<0, max> $succeeded
     * @param list<FailedCostPriceUpdateResult> $failures
     */
    public function __construct(
        public int $total,
        public int $succeeded,
        public array $failures,
        public bool $wholeBatchWriteFailed = false,
    ) {}

    public function allSucceeded(): bool
    {
        return $this->failures === [];
    }

    public function hasFailures(): bool
    {
        return $this->failures !== [];
    }
}
