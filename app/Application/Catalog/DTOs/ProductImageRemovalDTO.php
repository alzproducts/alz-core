<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

/**
 * A removed image on its way out of ShopWired.
 */
final readonly class ProductImageRemovalDTO
{
    /**
     * @param list<int> $shopwiredImageIds Every ShopWired image to delete, empty when ShopWired holds none
     * @param array<int, int> $variationImageIds Variation ID => the ShopWired image it showed before the first delete call
     */
    public function __construct(
        public Uuid $imageId,
        public IntId $productId,
        public array $shopwiredImageIds,
        public array $variationImageIds,
    ) {}
}
