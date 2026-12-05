<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\ValueObjects\IntId;

final readonly class StockChangeDataDTO
{
    public function __construct(
        public IntId $productId,
        public Sku $sku,
        public bool $isVariation,
        public int $newQuantity,
    ) {}
}
