<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Inventory\Enums\LockName;
use App\Application\Results\StockUpdateResult;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use Psr\Log\LoggerInterface;

final readonly class SyncFullStockToShopwiredUseCase
{
    private const int LOCK_TIMEOUT_SECONDS = 30;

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

        $outcome = $this->runSyncUnderLock();

        $this->logCompletionOutcome(
            $outcome['linnworks_count'],
            $outcome['local_count'],
            $outcome['toUpdate'],
            $outcome['result'],
        );
    }

    /**
     * @return array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null, linnworks_count: int, local_count: int}
     *
     * @throws LockAcquisitionException
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function runSyncUnderLock(): array
    {
        /** @var array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null, linnworks_count: int, local_count: int} $outcome */
        $outcome = $this->lockManager->withLock(
            LockName::StockSync->value,
            self::LOCK_TIMEOUT_SECONDS,
            self::LOCK_HOLD_SECONDS,
            fn(): array => $this->syncUnderLock(),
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
     * @return array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null, linnworks_count: int, local_count: int}
     *
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncUnderLock(): array
    {
        // intentional: fetched under the lock, so a delta sync that held it cannot leave this snapshot out of date
        $linnworksStock = $this->linnworksClient->getAllStockLevels();

        $this->logger->debug('Full stock sync: fetched from Linnworks', [
            'linnworks_count' => \count($linnworksStock),
        ]);

        $localStock = $this->stockRepository->getAllStockLevelsFlooredAtZero();
        $toUpdate = self::findDifferences($linnworksStock, $localStock, $this->stockRepository->getUnconfirmedPushSkus());

        return [
            'toUpdate' => $toUpdate,
            'result' => $toUpdate === [] ? null : $this->applyStockDiff($toUpdate),
            'linnworks_count' => \count($linnworksStock),
            'local_count' => \count($localStock),
        ];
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
        $this->stockRepository->markPushUnconfirmed($toUpdate);
        $result = $this->shopwiredClient->updateStockQuantity($toUpdate);

        $this->recordOutcome($result);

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
     * @throws AbstractApiException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function recordOutcome(StockUpdateResult $result): void
    {
        if ($result->pushed !== []) {
            $this->stockRepository->recordConfirmedPush($result->pushed);
        }

        if ($result->refused !== []) {
            $this->recordRefusedPush($result->refused);
        }
    }

    /**
     * @param list<ItemStockLevel> $refused
     *
     * @throws AbstractApiException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function recordRefusedPush(array $refused): void
    {
        $dropped = $this->stockRepository->recordRefusedPush($refused);

        if ($dropped !== []) {
            $this->logger->warning('Full stock sync: ShopWired has not accepted any push holding these SKUs, so they are pushed again only when their stock differs; one refused SKU fails its whole batch', [
                'skus' => \array_map(static fn(Sku $sku): string => $sku->value, $dropped),
                'refused_pushes' => ProductStockRepositoryInterface::MAX_REFUSED_PUSHES,
            ]);
        }
    }

    /**
     * @param list<ItemStockLevel> $linnworksStock
     * @param list<ItemStockLevel> $localStock
     * @param list<Sku>            $unconfirmed
     *
     * @return list<ItemStockLevel>
     */
    private static function findDifferences(array $linnworksStock, array $localStock, array $unconfirmed): array
    {
        $localMap = [];

        foreach ($localStock as $item) {
            $localMap[$item->sku->value] = $item->quantity;
        }

        $unconfirmedSkus = \array_flip(\array_map(static fn(Sku $sku): string => $sku->value, $unconfirmed));
        $differences = [];

        foreach ($linnworksStock as $item) {
            $sku = $item->sku->value;

            if (isset($localMap[$sku]) && ($localMap[$sku] !== $item->quantity || isset($unconfirmedSkus[$sku]))) {
                $differences[] = $item;
            }
        }

        return $differences;
    }
}
