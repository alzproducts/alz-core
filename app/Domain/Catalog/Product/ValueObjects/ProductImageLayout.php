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

        return new self(self::inDistinctPlaces($images), $variationImageIds);
    }

    /**
     * Numbers the images by their place in the list when they share positions, because a new image with a shared position would be listed after the others.
     *
     * @param list<ProductImage> $images
     *
     * @return list<ProductImage>
     */
    private static function inDistinctPlaces(array $images): array
    {
        $positions = \array_column($images, 'sortOrder');

        if (\count(\array_unique($positions)) === \count($positions)) {
            return $images;
        }

        return \array_map(
            static fn(ProductImage $image, int $place): ProductImage => new ProductImage($image->id, $image->url, $image->description, $place),
            $images,
            \array_keys($images),
        );
    }

    public function image(int $imageId): ?ProductImage
    {
        return \array_find($this->images, static fn(ProductImage $image): bool => $image->id === $imageId);
    }

    /**
     * Puts another picture in the old one's place, with its position.
     *
     * @param string|null $newAltText Null keeps the old picture's
     */
    public function withReplacement(int $replacedImageId, int $newImageId, string $newUrl, ?string $newAltText): self
    {
        return new self(
            \array_map(static fn(ProductImage $image): ProductImage => $image->id === $replacedImageId
                ? new ProductImage($newImageId, $newUrl, $newAltText ?? $image->description, $image->sortOrder)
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
        $positions = \array_column($listed, 'sortOrder', 'id');

        return \array_values(\array_filter(
            $this->inPlace($listed),
            static fn(ProductImage $image): bool => $image->sortOrder !== ($positions[$image->id] ?? null),
        ));
    }

    /**
     * @param list<ProductImage> $listed What ShopWired lists now, which can hold images that this layout does not know
     * @param list<ProductVariation> $variations What ShopWired holds now
     *
     * @return array<int, int> Variation ID => the one-based image position it should have, for each variation that has another
     */
    public function variationsToRelink(array $listed, array $variations): array
    {
        $positions = \array_flip(\array_column($this->inPlace($listed), 'id'));
        $relinks = [];

        foreach ($variations as $variation) {
            $index = $positions[$this->variationImageIds[$variation->id] ?? 0] ?? null;

            if ($index !== null && $variation->imageIndex !== $index + 1) {
                $relinks[$variation->id] = $index + 1;
            }
        }

        return $relinks;
    }

    /**
     * @param list<ProductImage> $listed
     *
     * @return list<ProductImage> The listed images in the order they have once each known one is back in its position
     */
    private function inPlace(array $listed): array
    {
        $placed = \array_map(
            fn(ProductImage $image): ProductImage => new ProductImage($image->id, $image->url, $image->description, $this->image($image->id)->sortOrder ?? $image->sortOrder),
            $listed,
        );
        \usort($placed, static fn(ProductImage $a, ProductImage $b): int => $a->sortOrder <=> $b->sortOrder);

        return $placed;
    }
}
