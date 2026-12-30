<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;

/**
 * An image on the ShopWired product.
 */
final class ShopPicture
{
    public private(set) ?int $deletedAt = null;

    /**
     * @param ShopCopy|null $copy null for an image that did not come from an upload
     * @param string $file its width and height, which is all the uploads look at
     */
    public function __construct(
        public readonly int $id,
        public readonly ?ShopCopy $copy,
        public readonly string $file,
        public readonly int $addedAt,
        public private(set) int $position,
    ) {}

    public function name(): string
    {
        return $this->copy?->name() ?? "picture {$this->id}";
    }

    public function delete(int $now): void
    {
        $this->deletedAt ??= $now;
    }

    public function moveTo(int $position): void
    {
        $this->position = $position;
    }

    public function toProductImage(): ProductImage
    {
        return new ProductImage($this->id, "https://shop.example.com/{$this->id}.jpg", null, $this->position);
    }
}
