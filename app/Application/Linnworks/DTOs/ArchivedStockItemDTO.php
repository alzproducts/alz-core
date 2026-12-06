<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\Inventory\ValueObjects\StockItemFull;

final readonly class ArchivedStockItemDTO
{
    public function __construct(
        public StockItemFull $stockItem,
        public bool $isArchived,
        public bool $isLogicallyDeleted,
    ) {}
}
