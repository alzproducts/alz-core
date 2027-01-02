<?php

declare(strict_types=1);

namespace App\Application\Linnworks\BulkCostPriceUpdate;

use App\Application\Contracts\Linnworks\CostPriceUpdateDispatcherInterface;
use App\Application\Contracts\Linnworks\StockItemSupplierRepositoryInterface;
use App\Application\Linnworks\BulkCostPriceUpdate\Results\BulkCostPriceDispatchResult;
use App\Application\Linnworks\UpdateCostPriceBySupplier\CostPriceBySupplierTransformer;
use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Psr\Log\LoggerInterface;

final readonly class DispatchBulkCostPriceJobsUseCase
{
    public const int CHUNK_SIZE = 100;

    public function __construct(
        private CostPriceUpdateDispatcherInterface $dispatcher,
        private StockItemSupplierRepositoryInterface $supplierRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<SupplierCostPriceBatchDTO> $batches
     *
     * @throws DatabaseExceptionInterface
     */
    public function execute(array $batches): BulkCostPriceDispatchResult
    {
        $this->logger->info('Dispatching bulk cost price update jobs', [
            'supplier_count' => \count($batches),
        ]);

        $result = $this->dispatchChunks($batches);

        $this->logger->info('Bulk cost price update jobs dispatched', [
            'supplier_count' => $result->supplierCount,
            'sku_count' => $result->skuCount,
            'jobs_dispatched' => $result->jobsDispatched,
        ]);

        return $result;
    }

    /**
     * @param list<SupplierCostPriceBatchDTO> $batches
     *
     * @throws DatabaseExceptionInterface
     */
    private function dispatchChunks(array $batches): BulkCostPriceDispatchResult
    {
        $jobs = [];
        $skuCount = 0;

        foreach ($batches as $batch) {
            foreach (\array_chunk($batch->commands, self::CHUNK_SIZE) as $chunk) {
                $jobs[] = [$batch->supplierName, $chunk, $this->currentCosts($batch->supplierName, $chunk)];
                $skuCount += \count($chunk);
            }
        }

        foreach ($jobs as [$supplierName, $chunk, $earlierCosts]) {
            $this->dispatcher->dispatchCostPriceBatch($supplierName, $chunk, $earlierCosts);
        }

        return new BulkCostPriceDispatchResult(\count($batches), $skuCount, \count($jobs));
    }

    /**
     * @param list<UpdateCostPriceCommand> $commands
     *
     * @throws DatabaseExceptionInterface
     */
    private function currentCosts(string $supplierName, array $commands): EarlierPrices
    {
        $skus = \array_map(static fn(UpdateCostPriceCommand $command): string => $command->sku->value, $commands);

        return new EarlierPrices(CostPriceBySupplierTransformer::localCosts(
            $supplierName,
            $this->supplierRepository->getSuppliersBySkus($skus),
        ));
    }
}
