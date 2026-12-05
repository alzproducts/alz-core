<?php

declare(strict_types=1);

namespace App\Domain\Inventory\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use Webmozart\Assert\Assert;

final readonly class ItemStockLevel
{
    public function __construct(
        public Sku $sku,
        public int $quantity,
    ) {
        Assert::greaterThanEq($quantity, 0, 'Quantity cannot be negative');
    }
}
