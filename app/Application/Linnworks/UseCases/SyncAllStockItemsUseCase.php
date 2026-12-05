<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\StockItemRepositoryInterface;
use App\Application\Results\SyncResult;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use Psr\Log\LoggerInterface;

final readonly class SyncAllStockItemsUseCase
{
    private const int PAGES_PER_BATCH = 5;

    private const int PROGRESS_LOG_INTERVAL = 5;

    public function __construct(
        private InventoryClientInterface $inventoryClient,
        private StockItemRepositoryInterface $stockItemRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return SyncResult
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function execute(): SyncResult
    {
        $this->logger->info('Starting full stock item sync from Linnworks');

        $totalFetched = 0;
        $totalSaved = 0;
        $totalFailed = 0;
        /** @var list<string> $allFailedReferences */
        $allFailedReferences = [];

        /** @var list<StockItemFull> $buffer */
        $buffer = [];
        $pagesBuffered = 0;
        $batchesFlushed = 0;

        foreach ($this->inventoryClient->iterateStockItemBatches() as $pageNumber => $stockItems) {
            $totalFetched += \count($stockItems);
            \array_push($buffer, ...$stockItems);
            $pagesBuffered++;

            $this->logger->debug('Fetched stock item page from API', [
                'page' => $pageNumber,
                'count' => \count($stockItems),
                'buffer_size' => \count($buffer),
            ]);

            if ($pagesBuffered >= self::PAGES_PER_BATCH) {
                $result = $this->flushBuffer($buffer, $pageNumber);
                $totalSaved += $result->saved;
                $totalFailed += $result->failed;
                \array_push($allFailedReferences, ...$result->failedReferences);

                $buffer = [];
                $pagesBuffered = 0;
                $batchesFlushed++;

                if ($batchesFlushed % self::PROGRESS_LOG_INTERVAL === 0) {
                    $this->logger->info('Stock item sync progress', [
                        'fetched' => $totalFetched,
                        'saved' => $totalSaved,
                        'failed' => $totalFailed,
                    ]);
                }
            }
        }

        if ($buffer !== []) {
            $result = $this->flushBuffer($buffer, 'final');
            $totalSaved += $result->saved;
            $totalFailed += $result->failed;
            \array_push($allFailedReferences, ...$result->failedReferences);
        }

        if ($totalFetched === 0) {
            $this->logger->info('Stock item sync completed: no items found in Linnworks');

            return SyncResult::empty();
        }

        $this->logger->info('Stock item sync completed', [
            'fetched' => $totalFetched,
            'saved' => $totalSaved,
            'failed' => $totalFailed,
        ]);

        return new SyncResult(
            fetched: $totalFetched,
            saved: $totalSaved,
            failed: $totalFailed,
            failedReferences: $allFailedReferences,
        );
    }

    /**
     * @param list<StockItemFull> $stockItems
     * @param int|string $batchIdentifier
     *
     * @throws ExternalServiceUnavailableException
     */
    private function flushBuffer(array $stockItems, int|string $batchIdentifier): SyncResult
    {
        $this->logger->debug('Flushing stock item batch to database', [
            'batch' => $batchIdentifier,
            'count' => \count($stockItems),
        ]);

        $saveResult = $this->stockItemRepository->saveMany($stockItems);

        if ($saveResult->hasFailures()) {
            $this->logger->error('Failed to save some stock items to database', [
                'batch' => $batchIdentifier,
                'failed_count' => $saveResult->failed,
                'failed_ids' => $saveResult->failedReferences,
            ]);
        }

        return new SyncResult(
            fetched: \count($stockItems),
            saved: $saveResult->succeeded,
            failed: $saveResult->failed,
            failedReferences: $saveResult->failedReferences,
        );
    }
}
