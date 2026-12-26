<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

/**
 * An image record as an upload to ShopWired needs it.
 */
final readonly class ProductImageUploadSubjectDTO
{
    /**
     * @param int|null $shopwiredImageId The image to replace, null for one that is new to the shop
     * @param ProductImageShopCopyVersionDTO|null $waitingShopCopy The copy to send, null when there is nothing to send
     * @param ProductImageUploadAttemptDTO|null $attempt An earlier add call whose result was never saved
     * @param string|null $altText For the waiting copy, null to keep the one the shop image has
     */
    public function __construct(
        public Uuid $imageId,
        public IntId $productId,
        public ?int $shopwiredImageId,
        public ?ProductImageShopCopyVersionDTO $waitingShopCopy,
        public ?ProductImageUploadAttemptDTO $attempt,
        public ?string $altText,
    ) {}
}
