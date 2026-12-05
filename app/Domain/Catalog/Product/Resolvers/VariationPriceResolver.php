<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Resolvers;

use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\ResolvedVariationPrices;

final readonly class VariationPriceResolver
{
    public const float SHOPWIRED_COST_NOT_SET = -1.0;

    public const float UNKNOWN_ZERO_COST = 0.0;

    public function resolve(
        ProductVariation $variation,
        float $parentPrice,
        ?float $parentCostPrice,
        ?float $parentSalePrice,
    ): ResolvedVariationPrices {
        return new ResolvedVariationPrices(
            price: $variation->priceOverride ?? $parentPrice,
            costPrice: $this->resolveCostPrice($variation->costPrice, $parentCostPrice),
            salePrice: $variation->salePrice ?? $parentSalePrice,
        );
    }

    private function resolveCostPrice(?float $variationCost, ?float $parentCost): ?float
    {
        $knownParentCost = $this->knownCostOrNull($parentCost);

        if ($variationCost === null || $variationCost === self::SHOPWIRED_COST_NOT_SET) {
            return $knownParentCost;
        }

        if ($variationCost === self::UNKNOWN_ZERO_COST) {
            return null;
        }

        return $variationCost;
    }

    private function knownCostOrNull(?float $cost): ?float
    {
        if ($cost === null || $cost === self::SHOPWIRED_COST_NOT_SET || $cost === self::UNKNOWN_ZERO_COST) {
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
