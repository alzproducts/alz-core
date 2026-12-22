<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Inventory\Enums\LockName;
use App\Application\Results\StockUpdateResult;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use Psr\Log\LoggerInterface;

final readonly class SyncFullStockToShopwiredUseCase
{
    private const int LOCK_TIMEOUT_SECONDS = 90;

    /**
     * Worst case 120 s: SyncFullStockToShopwiredJob, the only caller, is killed at its 90 s timeout, which a blocking
     * call can overrun by up to 30 s before the signal is handled. The ShopWired push has no fixed bound of its own (batches
     * grow with the diff), so the job timeout is the bound: raise this with it. Plus a 10 s margin.
     */
    private const int LOCK_HOLD_SECONDS = 130;

    public function __construct(
        private StockDashboardsClientInterface $linnworksClient,
        private ProductStockRepositoryInterface $stockRepository,
        private StockClientInterface $shopwiredClient,
        private LockManagerInterface $lockManager,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws LockAcquisitionException
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(): void
    {
        $this->logger->info('Full stock sync: starting');

        $linnworksStock = $this->linnworksClient->getAllStockLevels();

        $this->logger->debug('Full stock sync: fetched from Linnworks', [
            'linnworks_count' => \count($linnworksStock),
        ]);

        $outcome = $this->runSyncUnderLock($linnworksStock);

        $this->logCompletionOutcome(
            \count($linnworksStock),
            $outcome['local_count'],
            $outcome['toUpdate'],
            $outcome['result'],
        );
    }

    /**
     * @param list<ItemStockLevel> $linnworksStock
     *
     * @return array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null, local_count: int}
     *
     * @throws LockAcquisitionException
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function runSyncUnderLock(array $linnworksStock): array
    {
        /** @var array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null, local_count: int} $outcome */
        $outcome = $this->lockManager->withLock(
            LockName::StockSync->value,
            self::LOCK_TIMEOUT_SECONDS,
            self::LOCK_HOLD_SECONDS,
            fn(): array => $this->syncUnderLock($linnworksStock),
        );

        return $outcome;
    }

    /**
     * @param list<ItemStockLevel> $toUpdate
     */
    private function logCompletionOutcome(int $linnworksCount, int $localCount, array $toUpdate, ?StockUpdateResult $result): void
    {
        if ($toUpdate === []) {
            $this->logger->info('Full stock sync: no differences found', [
                'linnworks_count' => $linnworksCount,
                'local_count' => $localCount,
            ]);

            return;
        }

        $this->logger->info('Full stock sync: completed', [
            'linnworks_count' => $linnworksCount,
            'local_count' => $localCount,
            'attempted' => \count($toUpdate),
            'pushed' => $result !== null ? \count($result->pushed) : 0,
        ]);
    }

    /**
     * @param list<ItemStockLevel> $linnworksStock
     *
     * @return array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null, local_count: int}
     *
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncUnderLock(array $linnworksStock): array
    {
        $localStock = $this->stockRepository->getAllStockLevelsFlooredAtZero();
        $localCount = \count($localStock);
        $toUpdate = self::findDifferences($linnworksStock, $localStock);

        if ($toUpdate === []) {
            return ['toUpdate' => [], 'result' => null, 'local_count' => $localCount];
        }

        $result = $this->applyStockDiff($toUpdate);

        return ['toUpdate' => $toUpdate, 'result' => $result, 'local_count' => $localCount];
    }

    /**
     * @param list<ItemStockLevel> $toUpdate
     *
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function applyStockDiff(array $toUpdate): StockUpdateResult
    {
        $result = $this->shopwiredClient->updateStockQuantity($toUpdate);

        if ($result->pushed !== []) {
            $this->stockRepository->updateStockLevels($result->pushed);
        }

        if ($result->transportFailures !== []) {
            $this->logger->warning('Full stock sync: batch transport failure, local DB updated for pushed items', [
                'pushed_count' => \count($result->pushed),
                'total_attempted' => \count($toUpdate),
                'failure_count' => \count($result->transportFailures),
            ]);

            throw $result->transportFailures[0];
        }

        return $result;
    }

    /**
     * @param list<ItemStockLevel> $linnworksStock
     * @param list<ItemStockLevel> $localStock
     *
     * @return list<ItemStockLevel>
     */
    private static function findDifferences(array $linnworksStock, array $localStock): array
    {
        $localMap = [];

        foreach ($localStock as $item) {
            $localMap[$item->sku->value] = $item->quantity;
        }

        $differences = [];

        foreach ($linnworksStock as $item) {
            if (isset($localMap[$item->sku->value]) && $localMap[$item->sku->value] !== $item->quantity) {
                $differences[] = $item;
            }
        }

        return $differences;
    }
}
