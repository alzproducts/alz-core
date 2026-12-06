<?php

declare(strict_types=1);

namespace App\Application\Linnworks\BulkCostPriceUpdate;

use App\Application\Contracts\Linnworks\CostPriceUpdateDispatcherInterface;
use App\Application\Linnworks\BulkCostPriceUpdate\Results\BulkCostPriceDispatchResult;
use Psr\Log\LoggerInterface;

final readonly class DispatchBulkCostPriceJobsUseCase
{
    public const int CHUNK_SIZE = 100;

    public function __construct(
        private CostPriceUpdateDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<SupplierCostPriceBatchDTO> $batches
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
     */
    private function dispatchChunks(array $batches): BulkCostPriceDispatchResult
    {
        $skuCount = 0;
        $jobsDispatched = 0;

        foreach ($batches as $batch) {
            foreach (\array_chunk($batch->commands, self::CHUNK_SIZE) as $chunk) {
                $this->dispatcher->dispatchCostPriceBatch($batch->supplierName, $chunk);
                $skuCount += \count($chunk);
                $jobsDispatched++;
            }
        }

        return new BulkCostPriceDispatchResult(\count($batches), $skuCount, $jobsDispatched);
    }
}
