<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\Inventory\ValueObjects\StockItemSupplierStat;
use App\Domain\Inventory\ValueObjects\Supplier;
use App\Domain\ValueObjects\Guid;
use Generator;

interface InventoryClientInterface
{
    /**
     * @param bool $urgent true retries once, and only an error that came back quickly, for a caller short of time
     *
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function resolveStockItemId(Sku|Guid $identifier, bool $urgent = false): Guid;

    /**
     * @return Generator<int, list<StockItemFull>, mixed, void>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function iterateStockItemBatches(): Generator;

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws ResourceNotFoundException
     * @throws InvalidSkuException
     */
    public function getNewItemNumber(): Sku;

    /**
     * @param bool $urgent true retries once, and only an error that came back quickly, for a caller short of time
     *
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function getStockItemFull(Sku|Guid $identifier, bool $urgent = false): StockItemFull;

    /**
     * @param list<Sku> $skus
     *
     * @return array<string, Guid>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function resolveStockItemIds(array $skus): array;

    /**
     * @param list<Guid> $stockItemIds
     *
     * @return list<StockItemFull>
     *
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function getStockItemsFullByIds(array $stockItemIds): array;

    /**
     * @return list<Supplier>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function getSuppliers(): array;

    /**
     * @param list<Guid> $stockItemIds
     *
     * @return array<string, list<StockItemSupplierStat>>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function getStockSupplierStatsBulk(array $stockItemIds): array;
}
