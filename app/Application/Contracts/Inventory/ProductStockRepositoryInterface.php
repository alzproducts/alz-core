<?php

declare(strict_types=1);

namespace App\Application\Contracts\Inventory;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;

interface ProductStockRepositoryInterface
{
    /**
     * @return list<ItemStockLevel>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getAllStockLevelsFlooredAtZero(): array;

    /**
     * @param list<Sku> $skus
     *
     * @return list<ItemStockLevel>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getStockLevelsFlooredAtZeroBySkus(array $skus): array;

    /**
     * @param list<ItemStockLevel> $items
     *
     * @throws DatabaseExceptionInterface
     */
    public function updateStockLevels(array $items): void;
}
