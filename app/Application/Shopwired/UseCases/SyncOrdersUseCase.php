<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Results\SyncResult;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use Psr\Log\LoggerInterface;

final readonly class SyncOrdersUseCase
{
    private const int PAGES_PER_BATCH = 10;

    private const int PROGRESS_LOG_INTERVAL = 10;

    public function __construct(
        private OrderClientInterface $orderClient,
        private OrderRepositoryInterface $orderRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws ResourceNotAvailableException
     */
    public function execute(?int $maxPages = null): SyncResult
    {
        $syncType = $maxPages === null ? 'full' : "limited ({$maxPages} pages)";
        $this->logger->info("Starting {$syncType} order sync from ShopWired");

        $totalFetched = 0;
        $totalSaved = 0;
        $totalFailed = 0;
        /** @var list<int> $allFailedReferences */
        $allFailedReferences = [];

        /** @var list<Order> $buffer */
        $buffer = [];
        $pagesBuffered = 0;
        $batchesFlushed = 0;

        foreach ($this->orderClient->iterateOrderBatches($maxPages) as $pageNumber => $orders) {
            $totalFetched += \count($orders);
            $buffer = [...$buffer, ...$orders];
            $pagesBuffered++;

            $this->logger->debug('Fetched order page from API', [
                'page' => $pageNumber,
                'count' => \count($orders),
                'buffer_size' => \count($buffer),
            ]);

            if ($pagesBuffered >= self::PAGES_PER_BATCH) {
                $result = $this->flushBuffer($buffer, $pageNumber);
                $totalSaved += $result->saved;
                $totalFailed += $result->failed;
                $allFailedReferences = [...$allFailedReferences, ...$result->failedReferences];

                $buffer = [];
                $pagesBuffered = 0;
                self::releaseMemory();
                $batchesFlushed++;

                if ($batchesFlushed % self::PROGRESS_LOG_INTERVAL === 0) {
                    $this->logger->info('Order sync progress', [
                        'fetched' => $totalFetched,
                        'saved' => $totalSaved,
                        'failed' => $totalFailed,
                        'memory_current_mb' => \round(\memory_get_usage(false) / 1048576, 1),
                        'memory_peak_mb' => \round(\memory_get_peak_usage(true) / 1048576, 1),
                    ]);
                }
            }
        }

        if ($buffer !== []) {
            $result = $this->flushBuffer($buffer, 'final');
            $totalSaved += $result->saved;
            $totalFailed += $result->failed;
            $allFailedReferences = [...$allFailedReferences, ...$result->failedReferences];
        }

        if ($totalFetched === 0) {
            $this->logger->info('Order sync completed: no orders found in ShopWired');

            return SyncResult::empty();
        }

        $this->logger->info('Order sync completed', [
            'fetched' => $totalFetched,
            'saved' => $totalSaved,
            'failed' => $totalFailed,
            'memory_current_mb' => \round(\memory_get_usage(false) / 1048576, 1),
            'memory_peak_mb' => \round(\memory_get_peak_usage(true) / 1048576, 1),
        ]);

        return new SyncResult(
            fetched: $totalFetched,
            saved: $totalSaved,
            failed: $totalFailed,
            failedReferences: $allFailedReferences,
        );
    }

    private static function releaseMemory(): void
    {
        \gc_collect_cycles();
        \gc_mem_caches();
    }

    /**
     * @param list<Order> $orders
     *
     * @throws ExternalServiceUnavailableException
     */
    private function flushBuffer(array $orders, int|string $batchIdentifier): SyncResult
    {
        $this->logger->debug('Flushing order batch to database', [
            'batch' => $batchIdentifier,
            'count' => \count($orders),
        ]);

        $saveResult = $this->orderRepository->saveMany($orders);

        if ($saveResult->hasFailures()) {
            $this->logger->error('Failed to save some orders to database', [
                'batch' => $batchIdentifier,
                'failed_count' => $saveResult->failed,
                'failed_ids' => $saveResult->failedReferences,
            ]);
        }

        return new SyncResult(
            fetched: \count($orders),
            saved: $saveResult->succeeded,
            failed: $saveResult->failed,
            failedReferences: $saveResult->failedReferences,
        );
    }
}
