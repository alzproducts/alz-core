<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Transformers;

use App\Domain\Catalog\Product\Resolvers\VariationPriceResolver;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;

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

        return $map + self::variationPricingMap($product, $product->price, $product->salePrice);
    }

    /**
     * Each variation's pricing as it would be with this pricing on its parent.
     *
     * @return array<string, ProductRetailPricing>
     */
    public static function variationsUnderParentPricing(Product $product, ProductRetailPricing $parentPricing): array
    {
        return self::variationPricingMap(
            $product,
            $parentPricing->basePrice->toGross(),
            $parentPricing->salePrice?->toGross(),
        );
    }

    /**
     * @return array<string, ProductRetailPricing>
     */
    private static function variationPricingMap(Product $product, float $parentPrice, ?float $parentSalePrice): array
    {
        $map = [];

        foreach ($product->variations ?? [] as $variation) {
            if ($variation->sku === null || $variation->sku === '') {
                continue;
            }

            $map[$variation->sku] = ProductRetailPricing::forVariation(
                $variation->priceOverride,
                self::variationSalePrice($variation, $parentPrice, $parentSalePrice),
                $parentPrice,
            );
        }

        return $map;
    }

    /**
     * An inherited sale price counts only when it puts the variation on sale: ProductRetailPricing treats
     * any non-zero sale price as active, so a higher one would raise the variation's effective price.
     */
    private static function variationSalePrice(ProductVariation $variation, float $parentPrice, ?float $parentSalePrice): ?float
    {
        $resolved = (new VariationPriceResolver())->resolve($variation, $parentPrice, null, $parentSalePrice);

        return $resolved->isOnSale() ? $resolved->salePrice : $variation->salePrice;
    }
}
