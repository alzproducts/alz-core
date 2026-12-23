<?php

declare(strict_types=1);

namespace App\Application\Inventory\Services;

use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Inventory\Params\CreateStockItemParams;
use App\Domain\Catalog\Product\Commands\UpdateBasicProductCommand;
use App\Domain\Catalog\Product\Enums\ProductType;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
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
        private ProductClientInterface $shopwiredProductClient,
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
    public function generate(CreateStockItemParams $params, ProductVariation $variation): Sku
    {
        [$sku, $stockItemId] = $this->stockItemCreator->create($params);

        try {
            $this->shopwiredUpdateClient->update(new UpdateBasicProductCommand(
                identifier: IntId::from($variation->id),
                type: ProductType::Variation,
                newSku: $sku,
            ));
        } catch (Throwable $e) {
            if (! $this->tookSkuAnyway($e, $variation, $sku, $stockItemId)) {
                throw $e;
            }
        }

        return $sku;
    }

    /**
     * Unless ShopWired took the SKU or cannot be read, the Linnworks item is removed.
     */
    private function tookSkuAnyway(Throwable $error, ProductVariation $variation, Sku $sku, Guid $stockItemId): bool
    {
        try {
            $liveSku = $error instanceof ExternalServiceUnavailableException ? $this->readLiveSku($variation) : null;
        } catch (InvalidApiRequestException|AuthenticationExpiredException|ResourceNotAvailableException|ExternalServiceUnavailableException|InvalidApiResponseException $e) {
            $this->logUnconfirmed($variation, $sku, $stockItemId, $e);

            return false;
        }

        if ($liveSku === $sku->value) {
            return true;
        }

        $this->attemptRollback($stockItemId, $variation->id);

        return false;
    }

    private function logUnconfirmed(ProductVariation $variation, Sku $sku, Guid $stockItemId, Throwable $readError): void
    {
        $this->logger->critical('ShopWired SKU not confirmed, Linnworks item kept - check the variation by hand', [
            'variation_id' => $variation->id,
            'sku' => $sku->value,
            'stock_item_id' => $stockItemId->value,
            'error' => $readError->getMessage(),
        ]);
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    private function readLiveSku(ProductVariation $variation): ?string
    {
        $live = $this->shopwiredProductClient->getProductById($variation->productExternalId, retry: false);

        return \array_find(
            $live->variations ?? [],
            static fn(ProductVariation $candidate): bool => $candidate->id === $variation->id,
        )?->sku;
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
