<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\Resolvers\VariationImageResolver;

/**
 * Which picture sits where on a product, and which picture each variation shows.
 */
final readonly class ProductImageLayout
{
    /**
     * @param list<ProductImage> $images In the order ShopWired lists them
     * @param array<int, int> $variationImageIds Variation ID => image ID
     */
    public function __construct(
        public array $images,
        public array $variationImageIds,
    ) {}

    /**
     * @param list<ProductImage> $images
     * @param list<ProductVariation> $variations
     */
    public static function fromListing(array $images, array $variations): self
    {
        $resolver = new VariationImageResolver();
        $variationImageIds = [];

        foreach ($variations as $variation) {
            $image = $resolver->resolve($variation, $images);

            if ($image !== null) {
                $variationImageIds[$variation->id] = $image->id;
            }
        }

        return new self($images, $variationImageIds);
    }

    public function image(int $imageId): ?ProductImage
    {
        return \array_find($this->images, static fn(ProductImage $image): bool => $image->id === $imageId);
    }

    /**
     * Puts another picture in the old one's place, with its position and alt text.
     */
    public function withReplacement(int $replacedImageId, int $newImageId, string $newUrl): self
    {
        return new self(
            \array_map(static fn(ProductImage $image): ProductImage => $image->id === $replacedImageId
                ? new ProductImage($newImageId, $newUrl, $image->description, $image->sortOrder)
                : $image, $this->images),
            \array_map(static fn(int $imageId): int => $imageId === $replacedImageId ? $newImageId : $imageId, $this->variationImageIds),
        );
    }

    /**
     * @param list<ProductImage> $listed What ShopWired lists now
     *
     * @return list<ProductImage> The listed images that are out of place, each with the position it should have, lowest first
     */
    public function imagesOutOfPlace(array $listed): array
    {
        $moves = [];

        foreach ($listed as $image) {
            $position = $this->image($image->id)->sortOrder ?? $image->sortOrder;

            if ($position !== $image->sortOrder) {
                $moves[] = new ProductImage($image->id, $image->url, $image->description, $position);
            }
        }

        \usort($moves, static fn(ProductImage $a, ProductImage $b): int => $a->sortOrder <=> $b->sortOrder);

        return $moves;
    }

    /**
     * @param list<int> $presentImageIds The images still on the product
     * @param list<ProductVariation> $variations What ShopWired holds now
     *
     * @return array<int, int> Variation ID => the one-based image position it should have, for each variation that has another
     */
    public function variationsToRelink(array $presentImageIds, array $variations): array
    {
        $positions = \array_flip(\array_values(\array_intersect(\array_column($this->images, 'id'), $presentImageIds)));
        $relinks = [];

        foreach ($variations as $variation) {
            $index = $positions[$this->variationImageIds[$variation->id] ?? 0] ?? null;

            if ($index !== null && $variation->imageIndex !== $index + 1) {
                $relinks[$variation->id] = $index + 1;
            }
        }

        return $relinks;
    }
}
