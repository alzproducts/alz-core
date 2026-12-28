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
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class SaleStatePersistenceService
{
    public function __construct(
        private SaleSettingsRepositoryInterface $saleSettingsRepo,
        private SaleReconciliationDispatcherInterface $saleReconciliationDispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function persistSaleStateBeforePriceWrite(IntId $productId, ?SaleSettings $saleSettings): ?SaleSubmissionContext
    {
        if ($saleSettings?->removalReason !== null) {
            return $this->describeRemoval($productId, $saleSettings->removalReason);
        }

        if ($saleSettings !== null) {
            $this->handleSaleAddition($productId, $saleSettings);
        }

        return null;
    }

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     * @param list<Sku> $updatedSkus the SKUs whose new price ShopWired accepted
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteSettingsOnceSaleEnded(
        Product $product,
        array $skuUpdates,
        array $updatedSkus,
        DateTimeImmutable $removalStartedAt,
    ): void {
        if (! self::everyOnSaleSkuCleared($product, $skuUpdates, $updatedSkus)) {
            $this->logger->info('Preserving sale settings — other SKUs remain on sale', ['product_id' => $product->id]);

            return;
        }

        $this->saleSettingsRepo->deleteUnlessSavedAfter(IntId::from($product->id), $removalStartedAt);
        $this->logger->info('Deleted sale settings — all on-sale SKUs removed', ['product_id' => $product->id]);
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
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function describeRemoval(IntId $productId, SaleRemovalReason $reason): SaleSubmissionContext
    {
        $existingSettings = $this->saleSettingsRepo->findByProduct($productId);

        return $existingSettings !== null
            ? SaleSubmissionContext::fromSaleSettings($existingSettings, $reason)
            : new SaleSubmissionContext(removalReason: $reason);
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

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     * @param list<Sku> $updatedSkus
     */
    private static function everyOnSaleSkuCleared(Product $product, array $skuUpdates, array $updatedSkus): bool
    {
        $accepted = \array_fill_keys(\array_map(static fn(Sku $sku): string => $sku->value, $updatedSkus), true);

        $cleared = [];
        foreach ($skuUpdates as $cmd) {
            if ($cmd->clearsSalePrice() && isset($accepted[$cmd->sku->value])) {
                $cleared[$cmd->sku->value] = true;
            }
        }

        return \array_all($product->allOnSaleSkus(), static fn(Sku $sku): bool => isset($cleared[$sku->value]));
    }
}
