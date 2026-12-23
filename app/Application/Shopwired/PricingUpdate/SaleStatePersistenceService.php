<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate;

use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\SaleSubmissionContext;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class SaleStatePersistenceService
{
    public function __construct(
        private SaleSettingsRepositoryInterface $saleSettingsRepo,
        private SaleReconciliationDispatcherInterface $saleReconciliationDispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function persistSaleStateBeforePriceWrite(
        IntId $productId,
        ?SaleSettings $saleSettings,
        Product $product,
        array $skuUpdates,
    ): ?SaleSubmissionContext {
        if ($saleSettings?->removalReason !== null) {
            return $this->handleSaleRemoval($productId, $saleSettings->removalReason, $product, $skuUpdates);
        }

        if ($saleSettings !== null) {
            $this->handleSaleAddition($productId, $saleSettings);
        }

        return null;
    }

    /**
     * Stores and copies the sale settings of a request that writes no selling price, or reports a failure when there is no sale to apply them to.
     * Removal settings are ignored: only clearing sale prices ends a sale.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function persistSettingsWithoutPriceWrite(Product $product, ?SaleSettings $saleSettings): PriceUpdateResult
    {
        if ($saleSettings === null || $saleSettings->removalReason !== null) {
            return new PriceUpdateResult(total: 0);
        }

        if ($product->allOnSaleSkus() === []) {
            return new PriceUpdateResult(total: 0, permanentFailures: [
                new FailedPriceUpdateResult(sku: null, error: 'Sale settings not saved: the product is not on sale'),
            ]);
        }

        $productId = IntId::from($product->id);

        $this->handleSaleAddition($productId, $saleSettings);
        $this->copySettingsToShopwired($productId, $saleSettings);

        return new PriceUpdateResult(total: 0);
    }

    public function copySettingsToShopwired(IntId $productId, ?SaleSettings $saleSettings): void
    {
        if ($saleSettings === null || $saleSettings->removalReason !== null) {
            return;
        }

        // intentional: no on-sale check here; the add-to-sale job skips a product that is not on sale when it runs.
        $this->saleReconciliationDispatcher->dispatchAddToSale($productId);
    }

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function handleSaleRemoval(
        IntId $productId,
        SaleRemovalReason $reason,
        Product $product,
        array $skuUpdates,
    ): SaleSubmissionContext {
        $existingSettings = $this->saleSettingsRepo->findByProduct($productId);
        $context = $existingSettings !== null
            ? SaleSubmissionContext::fromSaleSettings($existingSettings, $reason)
            : new SaleSubmissionContext(removalReason: $reason);
        if (self::allOnSaleSkusBeingRemoved($product, $skuUpdates)) {
            $this->saleSettingsRepo->delete($productId);
            $this->logger->info('Deleted sale settings — all on-sale SKUs removed', ['product_id' => $productId->value]);
        } else {
            $this->logger->info('Preserving sale settings — other SKUs remain on sale', ['product_id' => $productId->value]);
        }

        return $context;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function handleSaleAddition(IntId $productId, SaleSettings $saleSettings): void
    {
        $this->saleSettingsRepo->save($productId, $saleSettings);
        $this->logger->info('Persisted sale settings', ['product_id' => $productId->value]);
    }

    /** @param list<UpdatePriceCommand> $skuUpdates */
    private static function allOnSaleSkusBeingRemoved(Product $product, array $skuUpdates): bool
    {
        $onSaleSkus = $product->allOnSaleSkus();
        if ($onSaleSkus === []) {
            return true;
        }

        $removals = [];
        foreach ($skuUpdates as $cmd) {
            if ($cmd->clearsSalePrice()) {
                $removals[$cmd->sku->value] = true;
            }
        }

        return \array_all($onSaleSkus, static fn(Sku $sku): bool => isset($removals[$sku->value]));
    }
}
