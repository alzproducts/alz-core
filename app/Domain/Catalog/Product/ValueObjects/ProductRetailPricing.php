<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\TaxType;

final readonly class ProductRetailPricing
{
    public function __construct(
        public Money $basePrice,
        public ?Money $salePrice = null,
        public ?Money $rrp = null,
    ) {}

    public static function forMainProduct(float $price, ?float $salePrice, ?float $rrp = null): self
    {
        return new self(
            basePrice: Money::inclusive($price),
            salePrice: $salePrice !== null ? Money::inclusive($salePrice) : null,
            rrp: $rrp !== null ? Money::inclusive($rrp) : null,
        );
    }

    public static function forVariation(?float $variationPrice, ?float $salePrice, float $parentPrice): self
    {
        return new self(
            basePrice: Money::inclusive($variationPrice ?? $parentPrice),
            salePrice: $salePrice !== null ? Money::inclusive($salePrice) : null,
        );
    }

    public function saleActive(): bool
    {
        return $this->salePrice !== null && ! $this->salePrice->isZero();
    }

    public function effectivePrice(): Money
    {
        return $this->salePrice !== null && ! $this->salePrice->isZero()
            ? $this->salePrice
            : $this->basePrice;
    }

    public function taxType(): TaxType
    {
        return $this->basePrice->taxType;
    }
}
