<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Application\Contracts\Inventory\SyncCursorRepositoryInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Enums\SyncCursorType;
use App\Application\Inventory\DTOs\StockLevelDeltaDTO;
use App\Application\Inventory\Enums\LockName;
use App\Application\Results\StockUpdateResult;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class SyncDeltaStockToShopwiredUseCase
{
    private const int LOCK_TIMEOUT_SECONDS = 120;

    private const int DEFAULT_LOOKBACK_HOURS = 24;

    private const int MAX_LOOKBACK_HOURS = 1;

    public function __construct(
        private StockDashboardsClientInterface $linnworksClient,
        private ProductStockRepositoryInterface $stockRepository,
        private SyncCursorRepositoryInterface $cursorRepository,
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
        $storedCursor = $this->cursorRepository->getLastSyncDate(SyncCursorType::LinnworksStockDelta);
        $since = $this->resolveSince($storedCursor);

        $this->logger->info('Delta stock sync: starting', [
            'stored_cursor' => $storedCursor?->format('Y-m-d H:i:s.v'),
            'since' => $since->format('Y-m-d H:i:s.v'),
        ]);

        $delta = $this->linnworksClient->getStockLevelsSince($since);

        if ($delta === []) {
            $this->logger->info('Delta stock sync: no changes since cursor', [
                'since' => $since->format('Y-m-d H:i:s.v'),
            ]);

            return;
        }

        $rawCount = \count($delta);
        $delta = self::deduplicateBySku($delta);

        $this->logger->debug('Delta stock sync: fetched from Linnworks', [
            'raw_rows' => $rawCount,
            'after_dedup' => \count($delta),
        ]);

        $skus = \array_map(static fn(StockLevelDeltaDTO $d): Sku => $d->sku, $delta);

        /** @var array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null} $outcome */
        $outcome = $this->lockManager->withLock(
            LockName::StockSync->value,
            self::LOCK_TIMEOUT_SECONDS,
            fn(): array => $this->syncUnderLock($delta, $skus),
        );

        /** @var non-empty-list<StockLevelDeltaDTO> $delta */
        $newCursor = $delta[\count($delta) - 1]->lastUpdateDate;
        $this->cursorRepository->updateLastSyncDate(SyncCursorType::LinnworksStockDelta, $newCursor);

        $result = $outcome['result'];
        $toUpdate = $outcome['toUpdate'];

        $this->logger->info('Delta stock sync: completed', [
            'since' => $since->format('Y-m-d H:i:s.v'),
            'delta_count' => \count($delta),
            'to_update' => \count($toUpdate),
            'pushed' => $result !== null ? \count($result->pushed) : 0,
            'new_cursor' => $newCursor->format('Y-m-d H:i:s.v'),
        ]);
    }

    private function resolveSince(?DateTimeImmutable $cursor): DateTimeImmutable
    {
        if ($cursor === null) {
            return new DateTimeImmutable(\sprintf('-%d hours', self::DEFAULT_LOOKBACK_HOURS));
        }

        $maxLookback = new DateTimeImmutable(\sprintf('-%d hours', self::MAX_LOOKBACK_HOURS));

        if ($cursor < $maxLookback) {
            $this->logger->info('Delta stock sync: cursor is stale, capping lookback window', [
                'cursor' => $cursor->format('Y-m-d H:i:s'),
                'capped_to' => $maxLookback->format('Y-m-d H:i:s'),
            ]);

            return $maxLookback;
        }

        return $cursor;
    }

    /**
     * @param list<StockLevelDeltaDTO> $delta
     * @param list<Sku>                $skus
     *
     * @return array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null}
     *
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncUnderLock(array $delta, array $skus): array
    {
        $localStock = $this->stockRepository->getStockLevelsBySkus($skus);
        $toUpdate = self::findDifferences($delta, $localStock);

        if ($toUpdate === []) {
            return ['toUpdate' => [], 'result' => null];
        }

        $result = $this->applyStockDiff($toUpdate);

        return ['toUpdate' => $toUpdate, 'result' => $result];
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
            $this->logger->warning('Delta stock sync: batch transport failure, local DB updated for pushed items', [
                'pushed_count' => \count($result->pushed),
                'total_attempted' => \count($toUpdate),
                'failure_count' => \count($result->transportFailures),
            ]);

            throw $result->transportFailures[0];
        }

        return $result;
    }

    /**
     * @param list<StockLevelDeltaDTO> $delta
     *
     * @return list<StockLevelDeltaDTO>
     */
    private static function deduplicateBySku(array $delta): array
    {
        $bySkuKey = [];

        foreach ($delta as $item) {
            $bySkuKey[$item->sku->value] = $item;
        }

        return \array_values($bySkuKey);
    }

    /**
     * @param list<StockLevelDeltaDTO> $delta
     * @param list<ItemStockLevel>     $localStock
     *
     * @return list<ItemStockLevel>
     */
    private static function findDifferences(array $delta, array $localStock): array
    {
        $localMap = [];

        foreach ($localStock as $item) {
            $localMap[$item->sku->value] = $item->quantity;
        }

        $differences = [];

        foreach ($delta as $item) {
            if (isset($localMap[$item->sku->value]) && $localMap[$item->sku->value] !== $item->level) {
                $differences[] = new ItemStockLevel($item->sku, $item->level);
            }
        }

        return $differences;
    }
}
