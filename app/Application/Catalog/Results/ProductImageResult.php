<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Application\Catalog\Enums\ProductImageStatus;
use App\Domain\ValueObjects\Uuid;

/**
 * An image of a product as staff see it.
 */
final readonly class ProductImageResult
{
    /**
     * @param int|null $shopwiredImageId Null until ShopWired holds the image
     * @param int|null $position ShopWired sort order, null until ShopWired holds the image
     * @param string|null $altText What the shop shows once the newest upload is live
     * @param ProductImageMasterResult|null $master The newest one, null when the image has none yet
     */
    public function __construct(
        public Uuid $imageId,
        public ?int $shopwiredImageId,
        public ?int $position,
        public ?string $url,
        public ?string $altText,
        public ?ProductImageMasterResult $master,
        public ProductImageStatus $status,
        public ?string $failureReason,
    ) {}
}
