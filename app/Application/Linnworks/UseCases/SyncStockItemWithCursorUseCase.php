<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Inventory\SyncCursorRepositoryInterface;
use App\Application\Contracts\Linnworks\LinnworksSyncDispatcherInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Enums\SyncCursorType;
use App\Application\Linnworks\DTOs\ModifiedStockItemDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class SyncStockItemWithCursorUseCase
{
    private const int DEFAULT_LOOKBACK_HOURS = 24;

    private const int MAX_LOOKBACK_HOURS = 48;

    private const int OVERFLOW_THRESHOLD = 500;

    public function __construct(
        private StockDashboardsClientInterface $dashboardsClient,
        private SyncCursorRepositoryInterface $cursorRepository,
        private LinnworksSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(): void
    {
        $storedCursor = $this->cursorRepository->getLastSyncDate(SyncCursorType::LinnworksStockItemFull);
        $since = $this->resolveSince($storedCursor);
        $this->logStart($storedCursor, $since);

        $modifiedItems = $this->dashboardsClient->getModifiedStockItemIdsSince($since);
        $this->processModifiedItems($modifiedItems, $since);
    }

    private function logStart(?DateTimeImmutable $storedCursor, DateTimeImmutable $since): void
    {
        $this->logger->info('Stock item cursor sync: starting', [
            'stored_cursor' => $storedCursor?->format('Y-m-d H:i:s.v'),
            'since' => $since->format('Y-m-d H:i:s.v'),
        ]);
    }

    /**
     * @param list<ModifiedStockItemDTO> $modifiedItems
     *
     * @throws AuthenticationExpiredException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    private function processModifiedItems(array $modifiedItems, DateTimeImmutable $since): void
    {
        if ($modifiedItems === []) {
            $this->logger->info('Stock item cursor sync: no changes since cursor', ['since' => $since->format('Y-m-d H:i:s.v')]);

            return;
        }

        if (\count($modifiedItems) >= self::OVERFLOW_THRESHOLD) {
            $this->handleOverflow($modifiedItems);

            return;
        }

        $this->dispatchAndAdvanceCursor($modifiedItems);
    }

    /**
     * @param non-empty-list<ModifiedStockItemDTO> $modifiedItems
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function handleOverflow(array $modifiedItems): void
    {
        $this->logger->warning('Stock item cursor sync: modified items hit threshold, triggering full sync', [
            'count' => \count($modifiedItems),
            'threshold' => self::OVERFLOW_THRESHOLD,
        ]);

        $this->dispatcher->dispatchFullStockItemsSync();

        $this->cursorRepository->updateLastSyncDate(
            SyncCursorType::LinnworksStockItemFull,
            new DateTimeImmutable('now'),
        );
    }

    /**
     * @param non-empty-list<ModifiedStockItemDTO> $modifiedItems
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function dispatchAndAdvanceCursor(array $modifiedItems): void
    {
        foreach ($modifiedItems as $item) {
            $this->dispatcher->dispatchStockItemSync($item->stockItemId);
        }

        $newCursor = $modifiedItems[\count($modifiedItems) - 1]->modifiedDate;
        $this->cursorRepository->updateLastSyncDate(SyncCursorType::LinnworksStockItemFull, $newCursor);

        $this->logger->info('Stock item cursor sync: completed', [
            'dispatched' => \count($modifiedItems),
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
            $this->logger->warning('Stock item cursor sync: cursor is stale, capping lookback window', [
                'cursor' => $cursor->format('Y-m-d H:i:s'),
                'capped_to' => $maxLookback->format('Y-m-d H:i:s'),
            ]);

            return $maxLookback;
        }

        return $cursor;
    }
}
