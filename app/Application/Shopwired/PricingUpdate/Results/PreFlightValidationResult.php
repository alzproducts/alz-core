<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\Results;

use App\Domain\Catalog\Product\ValueObjects\ResolvedPriceUpdate;

final readonly class PreFlightValidationResult
{
    /**
     * @param list<ResolvedPriceUpdate> $validated
     * @param list<SkippedPriceUpdateResult> $skipped
     * @param list<FailedPriceUpdateResult> $permanentFailures
     */
    public function __construct(
        public array $validated,
        public array $skipped,
        public array $permanentFailures,
    ) {}

    public function hasValidated(): bool
    {
        return $this->validated !== [];
    }

    /**
     * @return array<string, ResolvedPriceUpdate>
     */
    public function resolvedBySku(): array
    {
        $map = [];

        foreach ($this->validated as $resolved) {
            $map[$resolved->sku->value] = $resolved;
        }

        return $map;
    }
}
