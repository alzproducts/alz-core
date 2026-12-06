<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class ResolvedVariationPrices
{
    public function __construct(
        public float $price,
        public ?float $costPrice,
        public ?float $salePrice,
    ) {
        Assert::greaterThanEq($price, 0, 'Price cannot be negative');
        Assert::nullOrGreaterThan($costPrice, 0, 'Cost price must be greater than 0 if set');
        Assert::nullOrGreaterThanEq($salePrice, 0, 'Sale price cannot be negative');
    }

    public function isOnSale(): bool
    {
        return Product::isSaleActive($this->salePrice, $this->price);
    }

    public function effectivePrice(): float
    {
        if (Product::isSaleActive($this->salePrice, $this->price)) {
            /** @var float $salePrice */
            $salePrice = $this->salePrice;

            return $salePrice;
        }

        return $this->price;
    }

    public function marginPercent(): ?float
    {
        if ($this->costPrice === null) {
            return null;
        }

        return (($this->effectivePrice() - $this->costPrice) / $this->costPrice) * 100;
    }
}
