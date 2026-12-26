<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\ValueObjects\IntId;

/**
 * An image that ShopWired holds and that has no master yet.
 */
final readonly class ProductImageToImportDTO
{
    public function __construct(
        public IntId $productId,
        public ProductImage $image,
    ) {}
}
