<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;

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
        public ?ExternalServiceUnavailableException $linnworksOutage = null,
    ) {}

    /**
     * @param int<0, max> $total
     * @param list<FailedCostPriceUpdateResult> $failures
     */
    public static function linnworksBatchWriteFailed(int $total, array $failures, ExternalServiceUnavailableException $outage): self
    {
        return new self($total, 0, $failures, linnworksOutage: $outage);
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
