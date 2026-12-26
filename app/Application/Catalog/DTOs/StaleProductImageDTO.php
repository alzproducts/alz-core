<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Application\Catalog\Enums\ProductImageStep;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;

/**
 * An image whose current master is not in the shop as the current settings make it, or a removed one that may still be there.
 */
final readonly class StaleProductImageDTO
{
    public function __construct(
        public Uuid $imageId,
        public IntId $productId,
        public ProductImageStep $missingStep,
    ) {}
}
