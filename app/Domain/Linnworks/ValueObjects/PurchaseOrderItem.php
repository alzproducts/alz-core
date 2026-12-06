<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\ValueObjects;

use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\TaxRate;

final readonly class PurchaseOrderItem
{
    public function __construct(
        public Guid $pkPurchaseItemId,
        public Guid $fkStockItemId,
        public int $quantity,
        public int $delivered,
        public int $packQuantity,
        public int $packSize,
        public float $cost,
        public float $tax,
        public ?TaxRate $taxRate,
        public int $sortOrder,
    ) {}
}
