<?php

declare(strict_types=1);

namespace App\Application\Inventory\Services;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Inventory\Enums\LockName;
use App\Application\Inventory\Params\CreateStockItemParams;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Domain\Inventory\Commands\AddInventoryItemCommand;
use App\Domain\Inventory\ValueObjects\SupplierLinkParams;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use Psr\Log\LoggerInterface;

final readonly class LinnworksStockItemCreatorService
{
    private const int LOCK_TIMEOUT_SECONDS = 30;

    /**
     * Worst case 448 s: 3 Linnworks calls (GetNewItemNumber, AddInventoryItem and, when the add fails,
     * GetStockItemsFullByIds) x 92 s each (3 attempts x 30 s timeout + 2 x 1 s retry delay) = 276 s, plus 2 session fetches x 40 s (10 s cache-lock wait + 30 s login; one for an expired
     * cached session, one after a 401) and the 92 s replay of the call that got the 401. Rounded up for margin.
     */
    private const int LOCK_HOLD_SECONDS = 460;

    public function __construct(
        private InventoryClientInterface $inventoryClient,
        private InventoryUpdateClientInterface $inventoryUpdateClient,
        private LockManagerInterface $lockManager,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return array{Sku, Guid}
     *
     * @throws LockAcquisitionException
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidSkuException
     */
    public function create(CreateStockItemParams $params): array
    {
        $this->logger->debug('Creating Linnworks stock item', [
            'category_id' => $params->categoryId->value,
            'title' => $params->title,
        ]);

        $stockItemId = null;

        try {
            [$sku, $stockItemId] = $this->lockManager->withLock(
                LockName::SkuGeneration->value,
                self::LOCK_TIMEOUT_SECONDS,
                self::LOCK_HOLD_SECONDS,
                fn(): array => $this->addItemWithNewSku($params),
            );

            $this->completeItemSetup($stockItemId, $params);

            $this->logger->info('Linnworks stock item created', [
                'sku' => $sku->value,
                'stock_item_id' => $stockItemId->value,
            ]);

            return [$sku, $stockItemId];
        } catch (ResourceNotFoundException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $e) {
            if ($stockItemId !== null) {
                $this->attemptRollback($stockItemId, $params->title);
            }

            throw $e;
        }
    }

    /**
     * @return array{Sku, Guid}
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidSkuException
     */
    private function addItemWithNewSku(CreateStockItemParams $params): array
    {
        $sku = $this->inventoryClient->getNewItemNumber();

        $stockItemId = $this->inventoryUpdateClient->newStockItemId();

        try {
            $this->inventoryUpdateClient->addInventoryItem(
                stockItemId: $stockItemId,
                categoryId: $params->categoryId,
                command: self::buildAddItemCommand($sku, $params),
            );
        } catch (ResourceNotFoundException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $e) {
            // intentional: a refusal is checked too, since a retry of an add that was saved is refused as a duplicate
            if (! $this->wasAddedAnyway($stockItemId, $sku)) {
                throw $e;
            }
        }

        return [$sku, $stockItemId];
    }

    private function wasAddedAnyway(Guid $stockItemId, Sku $sku): bool
    {
        try {
            $this->inventoryClient->getStockItemFull($stockItemId);

            return true;
        } catch (ResourceNotFoundException) {
            return false;
        } catch (InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $e) {
            $this->logger->critical('Linnworks item may have been added without a SKU in ShopWired - check it by hand', [
                'stock_item_id' => $stockItemId->value,
                'sku' => $sku->value,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private static function buildAddItemCommand(Sku $sku, CreateStockItemParams $params): AddInventoryItemCommand
    {
        return new AddInventoryItemCommand(
            sku: $sku,
            title: $params->title,
            retailPrice: $params->retailPrice,
            purchasePrice: $params->purchasePrice,
            taxRate: $params->taxRate,
            barcode: $params->barcode,
            mpn: $params->mpn,
        );
    }

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function completeItemSetup(Guid $stockItemId, CreateStockItemParams $params): void
    {
        if ($params->supplierId !== null) {
            $this->linkDefaultSupplier($stockItemId, $params->supplierId, $params->purchasePrice, $params->supplierCode);
        }

        foreach ($params->extendedProperties as $name => $value) {
            $this->inventoryUpdateClient->addExtendedProperty(
                identifier: $stockItemId,
                name: $name,
                value: $value,
            );
        }

        if ($params->imageUrl !== null) {
            $this->inventoryUpdateClient->addImage($stockItemId, $params->imageUrl);
        }
    }

    /**
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function linkDefaultSupplier(Guid $stockItemId, Guid $supplierId, ?Money $purchasePrice, ?string $supplierCode): void
    {
        $this->inventoryUpdateClient->createSupplierStat(
            identifier: $stockItemId,
            params: new SupplierLinkParams(
                supplierId: $supplierId,
                purchasePrice: $purchasePrice,
                supplierCode: $supplierCode,
                isDefault: true,
            ),
        );
    }

    private function attemptRollback(Guid $stockItemId, string $title): void
    {
        try {
            $this->inventoryUpdateClient->deleteInventoryItem($stockItemId);
            $this->logger->info('Rolled back Linnworks item', [
                'stock_item_id' => $stockItemId->value,
                'title' => $title,
            ]);
        } catch (ResourceNotFoundException|InvalidApiRequestException|InvalidApiResponseException|AuthenticationExpiredException|ExternalServiceUnavailableException $e) {
            $this->logger->critical('Failed to rollback Linnworks item - manual cleanup required', [
                'stock_item_id' => $stockItemId->value,
                'title' => $title,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
