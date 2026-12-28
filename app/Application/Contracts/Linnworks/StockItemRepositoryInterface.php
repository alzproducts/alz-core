<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Linnworks\DTOs\ArchivedStockItemDTO;
use App\Application\Results\SaveManyResult;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Inventory\ValueObjects\InventoryFieldUpdate;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\ValueObjects\Guid;

/**
 * @extends RepositoryWriteInterface<StockItemFull>
 */
interface StockItemRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @param list<Guid> $archivedIds
     * @param list<Guid> $deletedIds
     *
     * @throws DatabaseExceptionInterface
     */
    public function syncArchivedFlags(array $archivedIds, array $deletedIds): void;

    /**
     * @param list<ArchivedStockItemDTO> $items
     *
     * @throws DatabaseExceptionInterface
     */
    public function upsertArchivedStockItems(array $items): SaveManyResult;

    /**
     * @param list<Guid> $compositeIds
     *
     * @throws DatabaseExceptionInterface
     */
    public function syncCompositeFlags(array $compositeIds): void;

    /**
     * @return array<string, Guid>
     *
     * @throws DatabaseExceptionInterface
     */
    public function resolveStockItemIdsBySkus(Sku ...$skus): array;

    /**
     * @param array<string, list<InventoryFieldUpdate>> $updatesBySku
     *
     * @throws DatabaseExceptionInterface
     */
    public function bulkUpdateInventoryFieldsBySkus(array $updatesBySku): int;
}
