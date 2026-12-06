<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\ValueObjects\IntId;

final readonly class PriceUpdateItemResult
{
    public function __construct(
        public Sku $sku,
        public bool $updated,
        public ?IntId $productId = null,
        public ?bool $isVariation = null,
    ) {}
}
