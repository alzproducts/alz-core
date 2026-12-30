<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageLayout;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;

/**
 * A product's pictures as ShopWired lists them, by position, and the one-based place in that list each variation points to.
 */
final readonly class ShopListing
{
    /** @var list<ProductImage> */
    public array $pictures;

    /**
     * @param list<ProductImage> $pictures those that share a position are listed in this order
     * @param array<int, int|null> $places variation ID => place
     */
    public function __construct(
        array $pictures,
        public array $places,
    ) {
        \usort($pictures, static fn(ProductImage $a, ProductImage $b): int => $a->sortOrder <=> $b->sortOrder);
        $this->pictures = $pictures;
    }

    /**
     * @return list<ProductVariation>
     */
    public function variations(): array
    {
        return \array_map(
            static fn(int $id, ?int $place): ProductVariation => new ProductVariation($id, 1, null, null, null, null, 0, null, null, null, $place),
            \array_keys($this->places),
            $this->places,
        );
    }

    /**
     * @return array<int, int> picture ID => position, in the order of the list
     */
    public function positions(): array
    {
        return \array_column($this->pictures, 'sortOrder', 'id');
    }

    public function picture(int $pictureId): ?ProductImage
    {
        return \array_find($this->pictures, static fn(ProductImage $picture): bool => $picture->id === $pictureId);
    }

    public function pictureShownBy(int $variationId): ?int
    {
        $wanted = $this->places[$variationId] ?? null;
        $place = 0;
        foreach ($this->pictures as $picture) {
            if (++$place === $wanted) {
                return $picture->id;
            }
        }

        return null;
    }

    public function hasSharedPosition(): bool
    {
        $positions = $this->positions();

        return \array_unique($positions) !== $positions;
    }

    public function with(ProductImage $picture): self
    {
        return new self([...$this->pictures, $picture], $this->places);
    }

    public function without(int $pictureId): self
    {
        return new self(\array_values(\array_filter($this->pictures, static fn(ProductImage $picture): bool => $picture->id !== $pictureId)), $this->places);
    }

    /**
     * @param array<int, int> $positions picture ID => its new position
     */
    public function moved(array $positions): self
    {
        return new self(\array_map(
            static fn(ProductImage $picture): ProductImage => new ProductImage($picture->id, $picture->url, $picture->description, $positions[$picture->id] ?? $picture->sortOrder),
            $this->pictures,
        ), $this->places);
    }

    public function renumbered(): self
    {
        return $this->moved(\array_flip(\array_column($this->pictures, 'id')));
    }

    /**
     * @param array<int, int|null> $places variation ID => its new place
     */
    public function pointed(array $places): self
    {
        return new self($this->pictures, \array_replace($this->places, $places));
    }
}
