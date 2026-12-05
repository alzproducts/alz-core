<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

final readonly class ClaimedOrderDTO
{
    public function __construct(
        public SourceOrderRowDTO $row,
        public OrderSyncClaimDTO $claim,
        public bool $lastAttempt,
    ) {}
}
