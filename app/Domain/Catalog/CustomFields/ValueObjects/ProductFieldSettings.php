<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

use App\Domain\Catalog\CustomFields\Enums\StockItemUpdateMode;

final readonly class ProductFieldSettings
{
    public function __construct(
        public ?StockItemUpdateMode $stockItemUpdateMode,
    ) {}
}
