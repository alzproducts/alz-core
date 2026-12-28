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
    public const int MAX_REFUSED_PUSHES = 5;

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
     * Call before the push, so that a lost reply or a dead worker leaves the SKUs unconfirmed. Each call counts one
     * attempt per SKU until a push of it is confirmed.
     *
     * @param list<ItemStockLevel> $items
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function markPushUnconfirmed(array $items): void;

    /**
     * Counts a push that failed and was certainly not stored, then drops the marks of the SKUs with MAX_REFUSED_PUSHES of
     * those, so that each is pushed again only when its numbers differ. A mark that also had a push with an unknown outcome is kept
     * until a push is confirmed, since ShopWired may hold that push's number.
     *
     * @param list<ItemStockLevel> $items
     *
     * @return list<Sku> the SKUs whose marks were dropped
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function recordRefusedPush(array $items): array;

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
