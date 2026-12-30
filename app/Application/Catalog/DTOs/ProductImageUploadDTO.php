<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductImageLayout;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

/**
 * An image that ShopWired holds, whose old image may still have to go and whose product may still be out of order.
 */
final readonly class ProductImageUploadDTO
{
    /**
     * @param int|null $replacedImageId The old ShopWired image, null for one that is new to the shop
     * @param ProductImageLayout|null $layout Where the product's images belong and the new one's alt text, null when there is no place to take and no alt text to set
     */
    public function __construct(
        public Uuid $imageId,
        public IntId $productId,
        public ProductImage $image,
        public ProductImageShopCopyVersionDTO $shopCopy,
        public ?int $replacedImageId,
        public ?ProductImageLayout $layout,
    ) {}
}
