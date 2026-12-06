<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Transformers;

use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;

final readonly class ProductRetailPricingTransformer
{
    /**
     * @return array<string, ProductRetailPricing>
     */
    public static function fromProduct(Product $product): array
    {
        $map = [];

        if ($product->sku !== null && $product->sku !== '') {
            $map[$product->sku] = ProductRetailPricing::forMainProduct($product->price, $product->salePrice, $product->comparePrice);
        }

        return $map + self::variationPricingMap($product);
    }

    /**
     * @return array<string, ProductRetailPricing>
     */
    private static function variationPricingMap(Product $product): array
    {
        $map = [];

        foreach ($product->variations ?? [] as $variation) {
            if ($variation->sku === null || $variation->sku === '') {
                continue;
            }

            $map[$variation->sku] = ProductRetailPricing::forVariation(
                $variation->priceOverride,
                $variation->salePrice,
                $product->price,
            );
        }

        return $map;
    }
}
