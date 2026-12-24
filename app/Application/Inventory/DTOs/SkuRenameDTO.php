<?php

declare(strict_types=1);

namespace App\Application\Inventory\DTOs;

use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\ValueObjects\Guid;

final readonly class SkuRenameDTO
{
    public function __construct(
        public string $changeId,
        public Sku $oldSku,
        public Sku $newSku,
        public Guid $stockItemId,
        public Product|ProductVariation $product,
    ) {}
}
