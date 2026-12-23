<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

use App\Application\Contracts\Inventory\SyncCursorRepositoryInterface;
use App\Application\Enums\SyncCursorType;
use DateTimeImmutable;

final class InMemorySyncCursor implements SyncCursorRepositoryInterface
{
    private ?DateTimeImmutable $date = null;

    public function getLastSyncDate(SyncCursorType $syncType): ?DateTimeImmutable
    {
        return $this->date;
    }

    public function updateLastSyncDate(SyncCursorType $syncType, DateTimeImmutable $date): void
    {
        $this->date = $date;
    }
}
