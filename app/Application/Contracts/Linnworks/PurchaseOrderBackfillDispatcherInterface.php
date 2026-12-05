<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use DateTimeImmutable;

interface PurchaseOrderBackfillDispatcherInterface
{
    public function dispatchDateRangeBackfill(DateTimeImmutable $from, DateTimeImmutable $to): void;

    public function dispatchAllBackfill(): void;
}
