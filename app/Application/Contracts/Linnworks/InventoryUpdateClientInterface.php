<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Inventory\Commands\AddInventoryItemCommand;
use App\Domain\Inventory\ValueObjects\ExtendedPropertyWrite;
use App\Domain\Inventory\ValueObjects\StockItemSupplierStat;
use App\Domain\Inventory\ValueObjects\SupplierLinkParams;
use App\Domain\ValueObjects\Guid;

interface InventoryUpdateClientInterface
{
    /**
     * @param bool $urgent true retries once, and only an error that came back quickly, for a caller short of time
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function updateSku(Sku|Guid $identifier, Sku $newSku, bool $urgent = false): void;

    /**
     * Makes an id for an item still to be added, so the caller can look for the item when the add gets no clear answer.
     */
    public function newStockItemId(): Guid;

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function addInventoryItem(Guid $stockItemId, Guid $categoryId, AddInventoryItemCommand $command): void;

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function createSupplierStat(Sku|Guid $identifier, SupplierLinkParams $params): void;

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function addExtendedProperty(Sku|Guid $identifier, string $name, string $value): void;

    /**
     * @param list<ExtendedPropertyWrite> $properties
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function setExtendedProperties(Sku|Guid $identifier, array $properties): void;

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function addImage(Sku|Guid $identifier, string $imageUrl): void;

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteInventoryItem(Sku|Guid $identifier): void;

    /**
     * Callers must fetch existing stats first and merge new prices before calling this
     * to avoid silently clearing fields (PUT semantics — missing keys are cleared).
     *
     * @param list<StockItemSupplierStat> $supplierStats
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function updateStockSupplierStats(array $supplierStats): void;
}
