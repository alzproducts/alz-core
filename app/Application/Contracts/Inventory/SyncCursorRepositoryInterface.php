<?php

declare(strict_types=1);

namespace App\Application\Contracts\Inventory;

use App\Application\Enums\SyncCursorType;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;

interface SyncCursorRepositoryInterface
{
    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getLastSyncDate(SyncCursorType $syncType): ?DateTimeImmutable;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function updateLastSyncDate(SyncCursorType $syncType, DateTimeImmutable $date): void;
}
