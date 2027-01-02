<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Events;

use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

final readonly class SkuRetailPricingUpdatedEvent
{
    public function __construct(
        public IntId $productId,
        public Sku $sku,
        public ProductRetailPricing $previousPrices,
        public ProductRetailPricing $newPrices,
        public DateTimeImmutable $changedAt,
    ) {}
}
