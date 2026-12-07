<?php

declare(strict_types=1);

namespace App\Application\Inventory\Services;

use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Inventory\Params\CreateStockItemParams;
use App\Domain\Catalog\Product\Commands\UpdateBasicProductCommand;
use App\Domain\Catalog\Product\Enums\ProductType;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class GenerateStockItemFromVariationService
{
    public function __construct(
        private LinnworksStockItemCreatorService $stockItemCreator,
        private InventoryUpdateClientInterface $inventoryUpdateClient,
        private BasicProductUpdateClientInterface $shopwiredUpdateClient,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws LockAcquisitionException
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidSkuException
     */
    public function generate(CreateStockItemParams $params, int $variationId): Sku
    {
        [$sku, $stockItemId] = $this->stockItemCreator->create($params);

        try {
            $this->shopwiredUpdateClient->update(new UpdateBasicProductCommand(
                identifier: IntId::from($variationId),
                type: ProductType::Variation,
                newSku: $sku,
            ));

            return $sku;
        } catch (Throwable $e) {
            $this->attemptRollback($stockItemId, $variationId);

            throw $e;
        }
    }

    private function attemptRollback(Guid $stockItemId, int $variationId): void
    {
        try {
            $this->inventoryUpdateClient->deleteInventoryItem($stockItemId);
            $this->logger->info('Rolled back Linnworks item after ShopWired failure', [
                'stock_item_id' => $stockItemId->value,
                'variation_id' => $variationId,
            ]);
        } catch (Throwable $e) {
            $this->logger->critical('Failed to rollback Linnworks item - manual cleanup required', [
                'stock_item_id' => $stockItemId->value,
                'variation_id' => $variationId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
