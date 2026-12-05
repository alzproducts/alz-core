<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Results\SyncResult;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use Psr\Log\LoggerInterface;

final readonly class SyncProductsUseCase
{
    private const int PAGES_PER_BATCH = 10;

    private const int PROGRESS_LOG_INTERVAL = 5;

    public function __construct(
        private ProductClientInterface $productClient,
        private ProductRepositoryInterface $productRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws ResourceNotAvailableException
     */
    public function execute(): SyncResult
    {
        $this->logger->info('Starting full product sync from ShopWired');

        $totalFetched = 0;
        $totalSaved = 0;
        $totalFailed = 0;
        /** @var list<int> $allFailedReferences */
        $allFailedReferences = [];

        /** @var list<Product> $buffer */
        $buffer = [];
        $pagesBuffered = 0;
        $batchesFlushed = 0;

        foreach ($this->productClient->iterateProductBatches() as $pageNumber => $products) {
            $totalFetched += \count($products);
            $buffer = [...$buffer, ...$products];
            $pagesBuffered++;

            $this->logger->debug('Fetched product page from API', [
                'page' => $pageNumber,
                'count' => \count($products),
                'buffer_size' => \count($buffer),
            ]);

            if ($pagesBuffered >= self::PAGES_PER_BATCH) {
                $result = $this->flushBuffer($buffer, $pageNumber);
                $totalSaved += $result->saved;
                $totalFailed += $result->failed;
                $allFailedReferences = [...$allFailedReferences, ...$result->failedReferences];

                $buffer = [];
                $pagesBuffered = 0;
                $batchesFlushed++;

                if ($batchesFlushed % self::PROGRESS_LOG_INTERVAL === 0) {
                    $this->logger->info('Product sync progress', [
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
            $allFailedReferences = [...$allFailedReferences, ...$result->failedReferences];
        }

        if ($totalFetched === 0) {
            $this->logger->info('Product sync completed: no products found in ShopWired');

            return SyncResult::empty();
        }

        $this->logger->info('Product sync completed', [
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
     * @param list<Product> $products
     *
     * @throws ExternalServiceUnavailableException
     */
    private function flushBuffer(array $products, int|string $batchIdentifier): SyncResult
    {
        $this->logger->debug('Flushing product batch to database', [
            'batch' => $batchIdentifier,
            'count' => \count($products),
        ]);

        $saveResult = $this->productRepository->saveMany($products);

        if ($saveResult->hasFailures()) {
            $this->logger->error('Failed to save some products to database', [
                'batch' => $batchIdentifier,
                'failed_count' => $saveResult->failed,
                'failed_ids' => $saveResult->failedReferences,
            ]);
        }

        return new SyncResult(
            fetched: \count($products),
            saved: $saveResult->succeeded,
            failed: $saveResult->failed,
            failedReferences: $saveResult->failedReferences,
        );
    }
}
