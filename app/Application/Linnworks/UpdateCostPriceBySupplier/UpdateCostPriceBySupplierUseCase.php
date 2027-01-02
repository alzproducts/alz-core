<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UpdateCostPriceBySupplier;

use App\Application\Catalog\Results\CostPriceUpdateResult;
use App\Application\Catalog\Results\FailedCostPriceUpdateResult;
use App\Application\Contracts\Catalog\CostPriceChangeLogRepositoryInterface;
use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Linnworks\LinnworksSyncDispatcherInterface;
use App\Application\Contracts\Linnworks\StockItemSupplierRepositoryInterface;
use App\Application\Linnworks\Resolvers\SupplierGuidResolver;
use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Catalog\Product\Validators\SkuSupplierLinkValidator;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\ProductSupplier;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Inventory\ValueObjects\StockItemSupplierStat;
use App\Domain\ValueObjects\Guid;
use Psr\Log\LoggerInterface;
use Webmozart\Assert\Assert;

final readonly class UpdateCostPriceBySupplierUseCase
{
    public function __construct(
        private InventoryClientInterface $inventoryClient,
        private InventoryUpdateClientInterface $inventoryUpdateClient,
        private StockItemSupplierRepositoryInterface $supplierRepository,
        private SupplierGuidResolver $supplierGuidResolver,
        private LinnworksSyncDispatcherInterface $syncDispatcher,
        private LoggerInterface $logger,
        private CostPriceChangeLogRepositoryInterface $changeLogRepository,
    ) {}

    /**
     * @param list<UpdateCostPriceCommand> $commands
     * @param EarlierPrices|null $earlierCosts given by a queued change, which then leaves a newer cost alone
     *
     * @throws ValidationFailedException
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws DatabaseExceptionInterface
     * @throws ExternalServiceUnavailableException
     */
    public function execute(string $supplierName, array $commands, ?EarlierPrices $earlierCosts = null): CostPriceUpdateResult
    {
        $this->logger->info('Bulk updating cost prices', ['count' => \count($commands), 'supplier_name' => $supplierName]);

        Assert::notEmpty($commands, 'At least one cost price command is required');
        $suppliersBySku = $this->runPreFlightValidation($supplierName, $commands);
        $commands = $this->withoutNewerCosts($supplierName, $commands, $earlierCosts, $suppliersBySku);

        if ($commands === []) {
            return new CostPriceUpdateResult(0, 0, []);
        }

        $linnworksWrite = $this->performBulkUpdate($supplierName, $commands);
        $result = $this->updateLocalDatabase($supplierName, $commands, $linnworksWrite);
        $this->recordChangeLogBestEffort($commands, $linnworksWrite);
        $this->dispatchReconciliationSyncs($result);
        $this->logResult($result);

        return $result;
    }

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function performBulkUpdate(string $supplierName, array $commands): LinnworksCostPriceWriteDTO
    {
        [$resolved, $mergedStats, $allFailures, $skuToGuid, $matchedStatBySku] = $this->resolveAndMerge($supplierName, $commands);
        if ($resolved === [] || $mergedStats === []) {
            return new LinnworksCostPriceWriteDTO(new CostPriceUpdateResult(\count($commands), 0, $allFailures), $skuToGuid, $matchedStatBySku);
        }
        $apiError = $this->tryUpdateStats($mergedStats);
        if ($apiError !== null) {
            $this->logBulkApiFailure($supplierName, \count($mergedStats), $apiError);
            $apiFailures = CostPriceBySupplierTransformer::buildApiFailures($resolved, 'Linnworks API error: ' . $apiError->getMessage(), $skuToGuid);

            return new LinnworksCostPriceWriteDTO(CostPriceUpdateResult::linnworksBatchWriteFailed(\count($commands), [...$allFailures, ...$apiFailures], self::asOutage($apiError)), $skuToGuid, $matchedStatBySku);
        }

        return new LinnworksCostPriceWriteDTO(new CostPriceUpdateResult(\count($commands), \count($mergedStats), $allFailures), $skuToGuid, $matchedStatBySku);
    }

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     *
     * @return array{list<UpdateCostPriceCommand>, list<StockItemSupplierStat>, list<FailedCostPriceUpdateResult>, array<string, Guid>, array<string, StockItemSupplierStat>}
     *
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws ResourceNotFoundException
     */
    private function resolveAndMerge(string $supplierName, array $commands): array
    {
        $skuToGuid = $this->inventoryClient->resolveStockItemIds(CostPriceBySupplierTransformer::extractUniqueSkus($commands));
        [$resolved, $failures] = CostPriceBySupplierTransformer::partitionByResolution($commands, $skuToGuid);
        if ($resolved === []) {
            return [$resolved, [], $failures, $skuToGuid, []];
        }
        $supplierGuid = $this->supplierGuidResolver->resolve($supplierName);
        $stockItemGuids = CostPriceBySupplierTransformer::extractStockItemGuids($resolved, $skuToGuid);
        $statsByStockItem = $this->inventoryClient->getStockSupplierStatsBulk($stockItemGuids);
        [$mergedStats, $mergeFailures, $matchedStatBySku] = CostPriceBySupplierTransformer::mergeSupplierPrices($resolved, $skuToGuid, $supplierGuid, $statsByStockItem);

        return [$resolved, $mergedStats, [...$failures, ...$mergeFailures], $skuToGuid, $matchedStatBySku];
    }

    /**
     * @param list<StockItemSupplierStat> $mergedStats
     */
    private function tryUpdateStats(array $mergedStats): ?AbstractApiException
    {
        try {
            $this->inventoryUpdateClient->updateStockSupplierStats($mergedStats);

            return null;
        } catch (AbstractApiException $e) {
            return $e;
        }
    }

    private static function asOutage(AbstractApiException $e): ExternalServiceUnavailableException
    {
        return $e instanceof ExternalServiceUnavailableException
            ? $e
            : new ExternalServiceUnavailableException($e->serviceName, previous: $e);
    }

    private function logBulkApiFailure(string $supplierName, int $resolvedCount, AbstractApiException $e): void
    {
        $this->logger->warning('Bulk supplier price update API call failed', [
            'supplier' => $supplierName,
            'resolved_count' => $resolvedCount,
            'error' => $e->getMessage(),
        ]);
    }

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     * @param array<string, list<ProductSupplier>> $suppliersBySku
     *
     * @return list<UpdateCostPriceCommand>
     */
    private function withoutNewerCosts(string $supplierName, array $commands, ?EarlierPrices $earlierCosts, array $suppliersBySku): array
    {
        if ($earlierCosts === null) {
            return $commands;
        }

        // intentional: compares the local cost with the local cost seen at queueing, as Linnworks may already have differed from it then.
        $localCosts = CostPriceBySupplierTransformer::localCosts($supplierName, $suppliersBySku);
        [$current, $newer] = CostPriceBySupplierTransformer::partitionByNewerCost($commands, $earlierCosts, $localCosts);

        foreach ($newer as $sku) {
            $this->logger->warning('Bulk cost price update: SKU skipped, a newer cost was saved after this change was queued', [
                'supplier_name' => $supplierName,
                'sku' => $sku->value,
            ]);
        }

        return $current;
    }

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     *
     * @return array<string, list<ProductSupplier>>
     *
     * @throws ValidationFailedException
     * @throws DatabaseExceptionInterface
     */
    private function runPreFlightValidation(string $supplierName, array $commands): array
    {
        $uniqueSkus = \array_values(\array_unique(\array_map(
            static fn(UpdateCostPriceCommand $c): string => $c->sku->value,
            $commands,
        )));

        $suppliersBySku = $this->supplierRepository->getSuppliersBySkus($uniqueSkus);

        (new SkuSupplierLinkValidator($commands, $supplierName, $suppliersBySku))->validate()->orFail();

        return $suppliersBySku;
    }

    /**
     * @param list<UpdateCostPriceCommand> $commands
     */
    private function updateLocalDatabase(
        string $supplierName,
        array $commands,
        LinnworksCostPriceWriteDTO $linnworksWrite,
    ): CostPriceUpdateResult {
        $result = $linnworksWrite->result;
        $purchasePricesBySku = CostPriceBySupplierTransformer::buildSucceededPriceMap($commands, $result);

        if ($purchasePricesBySku === []) {
            return $result;
        }

        try {
            $this->supplierRepository->bulkUpdatePurchasePrices($supplierName, $purchasePricesBySku);

            return $result;
        } catch (DatabaseExceptionInterface $e) {
            return $this->handleDbWriteFailure($commands, $result, $linnworksWrite->skuToGuid, $e);
        }
    }

    /**
     * @param list<UpdateCostPriceCommand> $commands
     * @param array<string, Guid> $skuToGuid
     */
    private function handleDbWriteFailure(
        array $commands,
        CostPriceUpdateResult $result,
        array $skuToGuid,
        DatabaseExceptionInterface $e,
    ): CostPriceUpdateResult {
        $this->logger->error('Failed to update local DB for cost prices — frontend will show stale data', [
            'count' => $result->succeeded,
            'error' => $e->getMessage(),
        ]);

        $dbFailures = CostPriceBySupplierTransformer::buildApiFailures($commands, 'Local DB update failed: ' . $e->getMessage(), $skuToGuid);

        return new CostPriceUpdateResult($result->total, 0, $dbFailures);
    }

    /**
     * @param list<UpdateCostPriceCommand> $commands
     */
    private function recordChangeLogBestEffort(array $commands, LinnworksCostPriceWriteDTO $linnworksWrite): void
    {
        $changes = CostPriceBySupplierTransformer::buildChangeRecords($commands, $linnworksWrite);

        try {
            $this->changeLogRepository->record($changes);
        } catch (DatabaseExceptionInterface $e) {
            $this->logger->error('Failed to record cost-price change log', ['error' => $e->getMessage(), 'changeCount' => \count($changes)]);
        }
    }

    private function dispatchReconciliationSyncs(CostPriceUpdateResult $result): void
    {
        foreach ($result->failures as $failure) {
            if ($failure->stockItemId !== null) {
                $this->syncDispatcher->dispatchStockItemSync($failure->stockItemId);
            }
        }
    }

    private function logResult(CostPriceUpdateResult $result): void
    {
        $this->logger->info('Bulk cost price update complete', [
            'total' => $result->total,
            'succeeded' => $result->succeeded,
            'failed' => \count($result->failures),
        ]);
    }
}
