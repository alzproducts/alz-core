<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

final readonly class SkuPriceChange
{
    public function __construct(
        public Sku $sku,
        public ProductRetailPricing $previousPrices,
        public ProductRetailPricing $newPrices,
    ) {}

    public function addedToSale(): bool
    {
        return ! $this->previousPrices->saleActive() && $this->newPrices->saleActive();
    }

    public function removedFromSale(): bool
    {
        return $this->previousPrices->saleActive() && ! $this->newPrices->saleActive();
    }

    public function saleChanged(): bool
    {
        return $this->previousPrices->saleActive()
            && $this->newPrices->saleActive()
            && $this->previousPrices->salePrice !== null
            && $this->newPrices->salePrice !== null
            && ! $this->previousPrices->salePrice->amountEquals($this->newPrices->salePrice);
    }
}
