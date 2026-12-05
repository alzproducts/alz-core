<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

final readonly class OrderSyncClaimRulesDTO
{
    public function __construct(
        public bool $forceRetry,
        public bool $refuseUnknownOutcome,
        public bool $retryItemMissing,
    ) {}
}
