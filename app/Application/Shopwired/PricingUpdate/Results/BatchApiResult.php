<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\Results;

use App\Domain\Catalog\Product\ValueObjects\Sku;

final class BatchApiResult
{
    public int $succeeded { get => \count($this->updatedSkus); }

    /**
     * @param list<Sku> $updatedSkus
     * @param list<FailedPriceUpdateResult> $permanentFailures
     * @param list<FailedPriceUpdateResult> $temporaryFailures
     */
    public function __construct(
        public readonly array $updatedSkus,
        public readonly array $permanentFailures,
        public readonly array $temporaryFailures,
    ) {}
}
