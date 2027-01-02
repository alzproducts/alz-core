<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\UseCases;

use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Shopwired\PricingUpdate\PriceCommandPreFlightService;
use App\Application\Shopwired\PricingUpdate\Results\BatchApiResult;
use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\SaleStatePersistenceService;
use App\Application\Shopwired\PricingUpdate\UnansweredPriceUpdateResolver;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Events\ProductPricingUpdatedEvent;
use App\Domain\Catalog\Product\Events\SkuRetailPricingUpdatedEvent;
use App\Domain\Catalog\Product\Resolvers\InheritedPriceChangeResolver;
use App\Domain\Catalog\Product\Transformers\ProductRetailPricingTransformer;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ResolvedPriceUpdate;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\SaleSubmissionContext;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Catalog\Product\ValueObjects\SkuPriceChange;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use Throwable;
use Webmozart\Assert\Assert;

final readonly class UpdateProductSellingPricesUseCase
{
    public function __construct(
        private PriceUpdateClientInterface $priceClient,
        private ProductRepositoryInterface $productRepo,
        private ProductSyncService $productSyncService,
        private SaleReconciliationDispatcherInterface $saleReconciliationDispatcher,
        private SaleStatePersistenceService $saleStatePersistence,
        private Dispatcher $events,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<UpdatePriceCommand> $skuUpdates
     * @param EarlierPrices|null $earlierPrices given by a queued change, which then leaves a newer price alone
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiResponseException
     * @throws DatabaseExceptionInterface
     * @throws ExternalServiceUnavailableException
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws ValidationFailedException
     * @throws MissingRequiredDataException
     */
    public function execute(array $skuUpdates, ?SaleSettings $saleSettings = null, ?EarlierPrices $earlierPrices = null): PriceUpdateResult
    {
        $this->logger->info('Updating product selling prices', [
            'sku_update_count' => \count($skuUpdates),
            'has_sale_settings' => $saleSettings !== null,
        ]);

        Assert::notEmpty($skuUpdates, 'At least one SKU update is required');

        $total = \count($skuUpdates);

        PriceCommandPreFlightService::validateVatRoundTrip($skuUpdates);

        $product = $this->productRepo->getProductByAnySku($skuUpdates[0]->sku);
        $productId = IntId::from($product->id);
        $currentPrices = ProductRetailPricingTransformer::fromProduct($product);

        $preFlight = PriceCommandPreFlightService::validateCommands($skuUpdates, $product, $currentPrices, $earlierPrices);

        if (! $preFlight->hasValidated()) {
            $settingsResult = $this->saleStatePersistence->persistSettingsWithoutPriceWrite($product, $saleSettings);

            return PriceUpdateResult::merge($total, [], PriceUpdateResult::fromPhases($total, $preFlight, null), $settingsResult);
        }

        $startedAt = new DateTimeImmutable();
        $saleSubmissionContext = $this->saleStatePersistence->persistSaleStateBeforePriceWrite($productId, $saleSettings);

        $commands = \array_map(
            static fn(ResolvedPriceUpdate $r): UpdatePriceCommand => $r->command,
            $preFlight->validated,
        );
        try {
            $apiResult = $this->sendToApi($commands);
            $changedAt = new DateTimeImmutable();
            $apiResult = UnansweredPriceUpdateResolver::resolve($apiResult, $preFlight->resolvedBySku(), $this->refreshFromShopwired($productId));
        } finally {
            $this->saleStatePersistence->copySettingsToShopwired($productId, $saleSettings);
        }

        if ($apiResult->updatedSkus !== []) {
            $priceChanges = self::priceChanges($product, $apiResult->updatedSkus, $preFlight->resolvedBySku());
            $this->dispatchEvents($productId, $priceChanges, $saleSubmissionContext, $changedAt);
            $this->saleReconciliationDispatcher->dispatchReconciliation($productId);

            if ($saleSubmissionContext !== null) {
                $this->saleStatePersistence->deleteSettingsOnceSaleEnded($product, $skuUpdates, $apiResult->updatedSkus, $startedAt);
            }
        }

        $result = PriceUpdateResult::fromPhases($total, $preFlight, $apiResult);
        $this->logCompletion($productId, $result);

        return $result;
    }

    private function logCompletion(IntId $productId, PriceUpdateResult $result): void
    {
        $this->logger->info('Product price update completed', [
            'product_id' => $productId->value,
            'total' => $result->total,
            'succeeded' => $result->succeeded,
            'skipped' => \count($result->skipped),
            'permanent_failures' => \count($result->permanentFailures),
            'temporary_failures' => \count($result->temporaryFailures),
        ]);
    }

    private function refreshFromShopwired(IntId $productId): ?Product
    {
        $readBack = null;

        try {
            $readBack = $this->productSyncService->refreshById($productId->value);
        } catch (Throwable $e) {
            $this->logger->warning('Post-update product sync failed (non-blocking)', [
                'product_id' => $productId->value,
                'exception' => $e->getMessage(),
            ]);
        }

        return $readBack;
    }

    /**
     * @param list<UpdatePriceCommand> $commands
     *
     * @throws InvalidApiResponseException
     * @throws ExternalServiceUnavailableException
     */
    private function sendToApi(array $commands): BatchApiResult
    {
        $clientResult = $this->priceClient->updatePrices($commands);

        [$permanentFailures, $temporaryFailures] = self::classifyTransportFailures(
            $clientResult->transportFailures,
        );

        /** @var list<Sku> $updatedSkus */
        $updatedSkus = [];

        foreach ($clientResult->results as $result) {
            if ($result->updated) {
                $updatedSkus[] = $result->sku;

                continue;
            }

            $permanentFailures[] = new FailedPriceUpdateResult(
                sku: $result->sku,
                error: 'SKU not updated — not found or API rejected',
            );
        }

        return new BatchApiResult(
            updatedSkus: $updatedSkus,
            permanentFailures: $permanentFailures,
            temporaryFailures: $temporaryFailures,
        );
    }

    /**
     * @param list<AbstractApiException> $failures
     *
     * @return array{list<FailedPriceUpdateResult>, list<FailedPriceUpdateResult>}
     */
    private static function classifyTransportFailures(array $failures): array
    {
        /** @var list<FailedPriceUpdateResult> $permanent */
        $permanent = [];
        /** @var list<FailedPriceUpdateResult> $temporary */
        $temporary = [];

        foreach ($failures as $failure) {
            if ($failure instanceof TransientApiFailure) {
                $temporary[] = new FailedPriceUpdateResult(sku: null, error: $failure->getMessage(), transientCause: $failure);
            } else {
                $permanent[] = new FailedPriceUpdateResult(sku: null, error: $failure->getMessage());
            }
        }

        return [$permanent, $temporary];
    }

    /**
     * @param list<Sku> $updatedSkus
     * @param array<string, ResolvedPriceUpdate> $resolvedBySku
     *
     * @return list<SkuPriceChange>
     *
     * @throws DatabaseExceptionInterface
     */
    private static function priceChanges(Product $productBefore, array $updatedSkus, array $resolvedBySku): array
    {
        $updated = \array_map(
            static function (Sku $sku) use ($resolvedBySku): SkuPriceChange {
                $resolved = $resolvedBySku[$sku->value] ?? null;
                Assert::notNull($resolved, "Updated SKU {$sku->value} must have a resolved price update");

                return new SkuPriceChange($sku, $resolved->currentPricing, $resolved->effectivePricing);
            },
            $updatedSkus,
        );

        return [...$updated, ...InheritedPriceChangeResolver::resolve($productBefore, $updated)];
    }

    /**
     * @param list<SkuPriceChange> $priceChanges
     *
     * @throws DatabaseExceptionInterface
     */
    private function dispatchEvents(
        IntId $productId,
        array $priceChanges,
        ?SaleSubmissionContext $saleSubmissionContext,
        DateTimeImmutable $changedAt,
    ): void {
        foreach ($priceChanges as $change) {
            $this->events->dispatch(new SkuRetailPricingUpdatedEvent(
                productId: $productId,
                sku: $change->sku,
                previousPrices: $change->previousPrices,
                newPrices: $change->newPrices,
                changedAt: $changedAt,
            ));
        }

        $this->events->dispatch(new ProductPricingUpdatedEvent($productId, $priceChanges, $saleSubmissionContext));
    }
}
