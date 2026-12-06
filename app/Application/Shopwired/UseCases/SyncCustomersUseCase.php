<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\CustomerClientInterface;
use App\Application\Contracts\Shopwired\CustomerRepositoryInterface;
use App\Application\Results\SyncResult;
use App\Domain\Customer\ValueObjects\Customer;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use Psr\Log\LoggerInterface;

final readonly class SyncCustomersUseCase
{
    private const int PAGES_PER_BATCH = 10;

    private const int PROGRESS_LOG_INTERVAL = 10;

    public function __construct(
        private CustomerClientInterface $customerClient,
        private CustomerRepositoryInterface $customerRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function execute(
        ?int $maxTradePages = null,
        ?int $maxNonTradePages = null,
    ): SyncResult {
        $syncType = match (true) {
            $maxTradePages === null && $maxNonTradePages === null => 'full',
            default => \sprintf('quick (%s trade, %s non-trade pages)', $maxTradePages ?? 'all', $maxNonTradePages ?? 'all'),
        };
        $this->logger->info("Starting {$syncType} customer sync from ShopWired");

        $totalFetched = 0;
        $totalSaved = 0;
        $totalFailed = 0;
        /** @var list<int> $allFailedReferences */
        $allFailedReferences = [];

        /** @var list<Customer> $buffer */
        $buffer = [];
        $pagesBuffered = 0;
        $batchesFlushed = 0;

        foreach ($this->customerClient->iterateCustomerBatches($maxTradePages, $maxNonTradePages) as $pageNumber => $customers) {
            $totalFetched += \count($customers);
            $buffer = [...$buffer, ...$customers];
            $pagesBuffered++;

            $this->logger->debug('Fetched customer page from API', [
                'page' => $pageNumber,
                'count' => \count($customers),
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
                    $this->logger->info('Customer sync progress', [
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
            $this->logger->info('Customer sync completed: no customers found in ShopWired');

            return SyncResult::empty();
        }

        $this->logger->info('Customer sync completed', [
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
     * @param list<Customer> $customers
     *
     * @throws ExternalServiceUnavailableException
     */
    private function flushBuffer(array $customers, int|string $batchIdentifier): SyncResult
    {
        // Deduplicate by customer ID (first-seen wins) — prevents cardinality violations
        // when pagination drift causes the same customer to appear on adjacent pages.
        // With created_desc sorting, earlier entries have newer data.
        $uniqueCustomers = [];
        foreach ($customers as $customer) {
            $uniqueCustomers[$customer->id] ??= $customer;
        }

        $deduplicatedCount = \count($customers) - \count($uniqueCustomers);
        if ($deduplicatedCount > 0) {
            $this->logger->debug('Deduplicated customers in batch', [
                'batch' => $batchIdentifier,
                'duplicates_removed' => $deduplicatedCount,
            ]);
        }

        $customers = \array_values($uniqueCustomers);

        $this->logger->debug('Flushing customer batch to database', [
            'batch' => $batchIdentifier,
            'count' => \count($customers),
        ]);

        $saveResult = $this->customerRepository->saveCustomersBulk($customers);

        if ($saveResult->hasFailures()) {
            $this->logger->error('Failed to save some customers to database', [
                'batch' => $batchIdentifier,
                'failed_count' => $saveResult->failed,
                'failed_ids' => $saveResult->failedReferences,
            ]);
        }

        return new SyncResult(
            fetched: \count($customers),
            saved: $saveResult->succeeded,
            failed: $saveResult->failed,
            failedReferences: $saveResult->failedReferences,
        );
    }
}
