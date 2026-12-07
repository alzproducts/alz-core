<?php

declare(strict_types=1);

namespace App\Application\Linnworks\UseCases;

use App\Application\Contracts\Inventory\SyncCursorRepositoryInterface;
use App\Application\Enums\SyncCursorType;
use App\Application\Results\SyncResult;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class SyncLinnworksCursorUseCase
{
    private const int DEFAULT_LOOKBACK_HOURS = 24;

    private const int MAX_LOOKBACK_HOURS = 2;

    public function __construct(
        private SyncLinnworksOrdersUseCase $ordersUseCase,
        private SyncCursorRepositoryInterface $cursorRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(): SyncResult
    {
        $this->logger->info('Syncing Linnworks orders by cursor');

        $storedCursor = $this->cursorRepository->getLastSyncDate(SyncCursorType::LinnworksOrdersCursor);
        $fromDate = $this->resolveFromDate($storedCursor);

        $this->logger->info('Linnworks cursor order sync: starting', [
            'stored_cursor' => $storedCursor?->format('Y-m-d H:i:s'),
            'from_date' => $fromDate->format('Y-m-d H:i:s'),
        ]);

        $result = $this->ordersUseCase->execute($fromDate);
        $this->advanceCursorIfReceived($result);

        return $result;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function advanceCursorIfReceived(SyncResult $result): void
    {
        if ($result->latestLastUpdated === null) {
            return;
        }

        $this->cursorRepository->updateLastSyncDate(
            SyncCursorType::LinnworksOrdersCursor,
            $result->latestLastUpdated,
        );

        $this->logger->info('Linnworks cursor order sync: cursor advanced', [
            'new_cursor' => $result->latestLastUpdated->format('Y-m-d H:i:s'),
            'fetched' => $result->fetched,
            'saved' => $result->saved,
        ]);
    }

    private function resolveFromDate(?DateTimeImmutable $cursor): DateTimeImmutable
    {
        if ($cursor === null) {
            return new DateTimeImmutable(\sprintf('-%d hours', self::DEFAULT_LOOKBACK_HOURS));
        }

        $maxLookback = new DateTimeImmutable(\sprintf('-%d hours', self::MAX_LOOKBACK_HOURS));

        if ($cursor < $maxLookback) {
            $this->logger->info('Linnworks cursor order sync: cursor is stale, capping lookback', [
                'cursor' => $cursor->format('Y-m-d H:i:s'),
                'capped_to' => $maxLookback->format('Y-m-d H:i:s'),
            ]);

            return $maxLookback;
        }

        return $cursor;
    }
}
