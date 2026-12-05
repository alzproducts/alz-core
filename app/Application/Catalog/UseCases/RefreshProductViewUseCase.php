<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Linnworks\UseCases\SyncStockItemBatchUseCase;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\PartialPersistenceFailureException;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class RefreshProductViewUseCase
{
    public function __construct(
        private ProductSyncService $productSync,
        private InventoryClientInterface $inventoryClient,
        private SyncStockItemBatchUseCase $syncStockItemBatch,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ResourceNotAvailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws MissingRequiredDataException
     * @throws ResourceNotFoundException
     * @throws PartialPersistenceFailureException
     */
    public function execute(IntId $productId): void
    {
        $this->logger->info('Refreshing product data', ['product_id' => $productId->value]);

        $product = $this->productSync->refreshById($productId->value);

        $this->syncLinnworksStockItems($product);

        $this->logger->info('Product refresh complete', ['product_id' => $productId->value]);
    }

    /**
     * @throws MissingRequiredDataException
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws PartialPersistenceFailureException
     */
    private function syncLinnworksStockItems(Product $product): void
    {
        $allSkus = $product->allSkus();

        if ($allSkus === []) {
            throw new MissingRequiredDataException(
                dataType: 'product SKUs',
                operation: 'product refresh',
                resolution: 'Ensure product has SKUs in ShopWired',
            );
        }

        $guids = $this->resolveStockItemGuids($allSkus);

        $this->syncStockItemBatch->execute($guids);
    }

    /**
     * @param list<Sku> $skus
     *
     * @return list<Guid>
     *
     * @throws MissingRequiredDataException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    private function resolveStockItemGuids(array $skus): array
    {
        $skuToGuid = $this->inventoryClient->resolveStockItemIds($skus);

        if ($skuToGuid === []) {
            throw new MissingRequiredDataException(
                dataType: 'Linnworks stock items',
                operation: 'product refresh',
                resolution: 'List product SKUs in Linnworks first',
            );
        }

        return \array_values($skuToGuid);
    }
}
