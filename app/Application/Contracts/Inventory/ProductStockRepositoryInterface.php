<?php

declare(strict_types=1);

namespace App\Application\Contracts\Inventory;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;

interface ProductStockRepositoryInterface
{
    /**
     * @return list<ItemStockLevel>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function getAllStockLevelsFlooredAtZero(): array;

    /**
     * @param list<Sku> $skus
     *
     * @return list<ItemStockLevel>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function getStockLevelsFlooredAtZeroBySkus(array $skus): array;

    /**
     * @param list<ItemStockLevel> $items
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function updateStockLevels(array $items): void;
}
