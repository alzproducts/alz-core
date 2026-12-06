<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use DateTimeImmutable;

interface LinnworksBackfillDispatcherInterface
{
    public function dispatchDateRangeBackfill(DateTimeImmutable $from, DateTimeImmutable $to): void;

    public function dispatchFullBackfill(): void;
}
