<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UpdateCostPriceBySupplier;

use App\Application\Catalog\Results\CostPriceUpdateResult;
use App\Domain\Inventory\ValueObjects\StockItemSupplierStat;
use App\Domain\ValueObjects\Guid;

final readonly class LinnworksCostPriceWriteDTO
{
    /**
     * @param array<string, Guid> $skuToGuid
     * @param array<string, StockItemSupplierStat> $previousStatBySku
     */
    public function __construct(
        public CostPriceUpdateResult $result,
        public array $skuToGuid,
        public array $previousStatBySku,
    ) {}
}
