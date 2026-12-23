<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Resolvers;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;

final readonly class VariationImageResolver
{
    /**
     * @param list<ProductImage> $parentImages
     */
    public function resolve(ProductVariation $variation, array $parentImages): ?ProductImage
    {
        return OneBasedIndexLookup::at($variation->imageIndex, $parentImages);
    }

    /**
     * @param list<int> $imageIds
     * @param list<ProductVariation> $variations
     * @param list<ProductImage> $parentImages
     *
     * @return list<ProductVariation> The variations that show one of the images
     */
    public function variationsShowing(array $imageIds, array $variations, array $parentImages): array
    {
        return \array_values(\array_filter(
            $variations,
            fn(ProductVariation $variation): bool => \in_array($this->resolve($variation, $parentImages)?->id, $imageIds, true),
        ));
    }

    /**
     * @param list<ProductImage> $parentImages
     */
    public function resolveUrl(ProductVariation $variation, array $parentImages): ?string
    {
        return $this->resolve($variation, $parentImages)?->url;
    }
}
