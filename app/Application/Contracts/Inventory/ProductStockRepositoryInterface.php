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
     * SKUs pushed to ShopWired with no confirmation yet: ShopWired may hold a number the local stock does not show.
     *
     * @return list<Sku>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function getUnconfirmedPushSkus(): array;

    /**
     * Call before the push, so that a lost reply or a dead worker leaves the SKUs unconfirmed.
     *
     * @param list<ItemStockLevel> $items
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function markPushUnconfirmed(array $items): void;

    /**
     * Stores the stock ShopWired confirmed and clears the SKUs' unconfirmed marks, in one transaction.
     *
     * @param list<ItemStockLevel> $items
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function recordConfirmedPush(array $items): void;
}
