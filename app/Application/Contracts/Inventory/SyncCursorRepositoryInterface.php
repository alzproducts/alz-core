<?php

declare(strict_types=1);

namespace App\Application\Contracts\Inventory;

use App\Application\Enums\SyncCursorType;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use DateTimeImmutable;

interface SyncCursorRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function getLastSyncDate(SyncCursorType $syncType): ?DateTimeImmutable;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function updateLastSyncDate(SyncCursorType $syncType, DateTimeImmutable $date): void;
}
