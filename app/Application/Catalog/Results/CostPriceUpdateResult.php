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
        private bool $linnworksBatchWriteFailed = false,
    ) {}

    /**
     * @param int<0, max> $total
     * @param list<FailedCostPriceUpdateResult> $failures
     */
    public static function linnworksBatchWriteFailed(int $total, array $failures): self
    {
        return new self($total, 0, $failures, linnworksBatchWriteFailed: true);
    }

    public function isRetryableLinnworksOutage(): bool
    {
        return $this->linnworksBatchWriteFailed;
    }

    public function allSucceeded(): bool
    {
        return $this->failures === [];
    }

    public function hasFailures(): bool
    {
        return $this->failures !== [];
    }
}
