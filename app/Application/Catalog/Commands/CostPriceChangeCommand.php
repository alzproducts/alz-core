<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;

final readonly class CostPriceChangeCommand
{
    public function __construct(
        public Sku $sku,
        public Guid $supplierId,
        public string $supplierName,
        public Money $oldPrice,
        public Money $newPrice,
    ) {}
}
