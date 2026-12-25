<?php

declare(strict_types=1);

namespace App\Application\Inventory\UseCases;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Application\Contracts\Inventory\SyncCursorRepositoryInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Enums\SyncCursorType;
use App\Application\Inventory\DTOs\StockLevelDeltaBatchDTO;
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
    private const int LOCK_TIMEOUT_SECONDS = 20;

    /**
     * Worst case 90 s: SyncDeltaStockToShopwiredJob, the only caller, is killed at its 60 s timeout, which a blocking
     * call can overrun by up to 30 s before the signal is handled. The ShopWired push has no fixed bound of its own (batches
     * grow with the diff), so the job timeout is the bound: raise this with it. Plus a 40 s margin.
     */
    private const int LOCK_HOLD_SECONDS = 130;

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
        $this->logger->info('Syncing delta stock to ShopWired');

        $this->lockManager->withLock(
            LockName::StockSync->value,
            self::LOCK_TIMEOUT_SECONDS,
            self::LOCK_HOLD_SECONDS,
            function (): void {
                $this->syncUnderLock();
            },
        );
    }

    /**
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncUnderLock(): void
    {
        $storedCursor = $this->cursorRepository->getLastSyncDate(SyncCursorType::LinnworksStockDelta);
        $since = $this->resolveSince($storedCursor);
        $this->logStarting($storedCursor, $since);

        // intentional: fetched under the lock, so a full sync that held it cannot leave these quantities out of date
        $batch = $this->linnworksClient->getStockLevelsSince($since);
        $newCursor = $batch->latestUpdateDate();

        if ($newCursor === null) {
            $this->logger->info('Delta stock sync: no changes since cursor', ['since' => $since->format('Y-m-d H:i:s.v')]);

            return;
        }

        $this->syncBatch($batch, $since, $newCursor);
    }

    private function logStarting(?DateTimeImmutable $storedCursor, DateTimeImmutable $since): void
    {
        $this->logger->info('Delta stock sync: starting', [
            'stored_cursor' => $storedCursor?->format('Y-m-d H:i:s.v'),
            'since' => $since->format('Y-m-d H:i:s.v'),
        ]);
    }

    /**
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function syncBatch(StockLevelDeltaBatchDTO $batch, DateTimeImmutable $since, DateTimeImmutable $newCursor): void
    {
        $delta = $batch->latestPerSku();

        $this->logger->debug('Delta stock sync: fetched from Linnworks', [
            'raw_rows' => \count($batch->rows),
            'after_dedup' => \count($delta),
        ]);

        $outcome = $this->pushDifferences($delta);

        $this->cursorRepository->updateLastSyncDate(SyncCursorType::LinnworksStockDelta, $newCursor);
        $this->logCompleted($since, \count($delta), $outcome, $newCursor);
    }

    /**
     * @param array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null} $outcome
     */
    private function logCompleted(DateTimeImmutable $since, int $deltaCount, array $outcome, DateTimeImmutable $newCursor): void
    {
        $this->logger->info('Delta stock sync: completed', [
            'since' => $since->format('Y-m-d H:i:s.v'),
            'delta_count' => $deltaCount,
            'to_update' => \count($outcome['toUpdate']),
            'pushed' => $outcome['result'] !== null ? \count($outcome['result']->pushed) : 0,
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
     *
     * @return array{toUpdate: list<ItemStockLevel>, result: StockUpdateResult|null}
     *
     * @throws AbstractApiException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function pushDifferences(array $delta): array
    {
        $skus = \array_map(static fn(StockLevelDeltaDTO $d): Sku => $d->sku, $delta);
        $localStock = $this->stockRepository->getStockLevelsFlooredAtZeroBySkus($skus);
        $toUpdate = self::findDifferences($delta, $localStock, $this->stockRepository->getUnconfirmedPushSkus());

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
        $this->stockRepository->markPushUnconfirmed($toUpdate);
        $result = $this->shopwiredClient->updateStockQuantity($toUpdate);

        $this->recordOutcome($result);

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
            $this->logger->warning('Delta stock sync: ShopWired has not accepted any push holding these SKUs, so they are pushed again only when their stock differs; one refused SKU fails its whole batch', [
                'skus' => \array_map(static fn(Sku $sku): string => $sku->value, $dropped),
                'refused_pushes' => ProductStockRepositoryInterface::MAX_REFUSED_PUSHES,
            ]);
        }
    }

    /**
     * @param list<StockLevelDeltaDTO> $delta
     * @param list<ItemStockLevel>     $localStock
     * @param list<Sku>                $unconfirmed
     *
     * @return list<ItemStockLevel>
     */
    private static function findDifferences(array $delta, array $localStock, array $unconfirmed): array
    {
        $localMap = [];

        foreach ($localStock as $item) {
            $localMap[$item->sku->value] = $item->quantity;
        }

        $unconfirmedSkus = \array_flip(\array_map(static fn(Sku $sku): string => $sku->value, $unconfirmed));
        $differences = [];

        foreach ($delta as $item) {
            $sku = $item->sku->value;

            if (isset($localMap[$sku]) && ($localMap[$sku] !== $item->level || isset($unconfirmedSkus[$sku]))) {
                $differences[] = new ItemStockLevel($item->sku, $item->level);
            }
        }

        return $differences;
    }
}
