<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

use App\Domain\ValueObjects\DateRange;

final readonly class OrderRangeRunDTO
{
    public function __construct(
        public string $realmId,
        public DateRange $range,
        public bool $forceRetry,
        public string $runId,
    ) {}
}
