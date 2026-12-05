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
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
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
     *
     * @throws ValidationFailedException
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(string $supplierName, array $commands): CostPriceUpdateResult
    {
        Assert::notEmpty($commands, 'At least one cost price command is required');
        $this->logStart($supplierName, $commands);
        $this->runPreFlightValidation($supplierName, $commands);
        [$linnworksResult, $skuToGuid, $matchedStatBySku] = $this->performBulkUpdate($supplierName, $commands);
        $result = $this->updateLocalDatabase($supplierName, $commands, $linnworksResult, $skuToGuid);
        $this->recordChangeLogBestEffort($commands, $matchedStatBySku, $linnworksResult);
        $this->dispatchReconciliationSyncs($result);
        $this->logResult($result);

        return $result;
    }

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     *
     * @return array{CostPriceUpdateResult, array<string, Guid>, array<string, StockItemSupplierStat>}
     *
     * @throws ResourceNotFoundException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function performBulkUpdate(string $supplierName, array $commands): array
    {
        [$resolved, $mergedStats, $allFailures, $skuToGuid, $matchedStatBySku] = $this->resolveAndMerge($supplierName, $commands);
        if ($resolved === [] || $mergedStats === []) {
            return [new CostPriceUpdateResult(\count($commands), 0, $allFailures), $skuToGuid, $matchedStatBySku];
        }
        $apiError = $this->tryUpdateStats($mergedStats);
        if ($apiError !== null) {
            $this->logBulkApiFailure($supplierName, \count($mergedStats), $apiError);
            $apiFailures = CostPriceBySupplierTransformer::buildApiFailures($resolved, 'Linnworks API error: ' . $apiError->getMessage(), $skuToGuid);

            return [new CostPriceUpdateResult(\count($commands), 0, [...$allFailures, ...$apiFailures], wholeBatchWriteFailed: true), $skuToGuid, $matchedStatBySku];
        }

        return [new CostPriceUpdateResult(\count($commands), \count($mergedStats), $allFailures), $skuToGuid, $matchedStatBySku];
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
     *
     * @throws ValidationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function runPreFlightValidation(string $supplierName, array $commands): void
    {
        $uniqueSkus = \array_values(\array_unique(\array_map(
            static fn(UpdateCostPriceCommand $c): string => $c->sku->value,
            $commands,
        )));

        $suppliersBySku = $this->supplierRepository->getSuppliersBySkus($uniqueSkus);

        (new SkuSupplierLinkValidator($commands, $supplierName, $suppliersBySku))->validate()->orFail();
    }

    /**
     * @param list<UpdateCostPriceCommand> $commands
     * @param array<string, Guid> $skuToGuid
     */
    private function updateLocalDatabase(
        string $supplierName,
        array $commands,
        CostPriceUpdateResult $result,
        array $skuToGuid,
    ): CostPriceUpdateResult {
        $purchasePricesBySku = CostPriceBySupplierTransformer::buildSucceededPriceMap($commands, $result);

        if ($purchasePricesBySku === []) {
            return $result;
        }

        try {
            $this->supplierRepository->bulkUpdatePurchasePrices($supplierName, $purchasePricesBySku);

            return $result;
        } catch (DatabaseOperationFailedException|DuplicateRecordException|ExternalServiceUnavailableException $e) {
            return $this->handleDbWriteFailure($commands, $result, $skuToGuid, $e);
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
        DatabaseOperationFailedException|DuplicateRecordException|ExternalServiceUnavailableException $e,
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
     * @param array<string, StockItemSupplierStat> $matchedStatBySku
     */
    private function recordChangeLogBestEffort(array $commands, array $matchedStatBySku, CostPriceUpdateResult $linnworksResult): void
    {
        $changes = CostPriceBySupplierTransformer::buildChangeRecords($commands, $matchedStatBySku, $linnworksResult);

        try {
            $this->changeLogRepository->record($changes);
        } catch (DatabaseOperationFailedException|DuplicateRecordException|ExternalServiceUnavailableException $e) {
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

    /**
     * @param non-empty-list<UpdateCostPriceCommand> $commands
     */
    private function logStart(string $supplierName, array $commands): void
    {
        $this->logger->info('Bulk updating cost prices', [
            'count' => \count($commands),
            'supplier_name' => $supplierName,
        ]);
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
