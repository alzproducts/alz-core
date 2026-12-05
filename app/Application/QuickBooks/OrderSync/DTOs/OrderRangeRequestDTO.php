<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

use App\Domain\ValueObjects\DateRange;

final readonly class OrderRangeRequestDTO
{
    public function __construct(
        public DateRange $range,
        public bool $forceRetry,
    ) {}
}
