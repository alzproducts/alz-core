<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Resolvers;

use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\ResolvedVariationPrices;

final readonly class VariationPriceResolver
{
    public function resolve(
        ProductVariation $variation,
        float $parentPrice,
        ?float $parentCostPrice,
        ?float $parentSalePrice,
    ): ResolvedVariationPrices {
        return new ResolvedVariationPrices(
            price: $variation->price ?? $parentPrice,
            costPrice: $this->resolveCostPrice($variation->costPrice, $parentCostPrice),
            salePrice: $variation->salePrice ?? $parentSalePrice,
        );
    }

    private function resolveCostPrice(?float $variationCost, ?float $parentCost): ?float
    {
        $normalizedParent = $this->normalizeSentinel($parentCost);

        if ($variationCost === null || $variationCost === -1.0) {
            return $normalizedParent;
        }

        if ($variationCost === 0.0) {
            return null;
        }

        return $variationCost;
    }

    private function normalizeSentinel(?float $cost): ?float
    {
        if ($cost === null || $cost === -1.0 || $cost === 0.0) {
            return null;
        }

        return $cost;
    }

    public function resolveFromProduct(
        ProductVariation $variation,
        Product $product,
    ): ResolvedVariationPrices {
        return $this->resolve(
            $variation,
            $product->price,
            $product->costPrice,
            $product->salePrice,
        );
    }
}
