<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\Results;

use App\Domain\Catalog\Product\ValueObjects\Sku;

final readonly class SkippedPriceUpdateResult
{
    public function __construct(
        public Sku $sku,
        public string $reason,
        public bool $newerPriceKept = false,
    ) {}
}
