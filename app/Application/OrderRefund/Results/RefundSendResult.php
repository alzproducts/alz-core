<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Results;

use App\Domain\OrderRefund\Enums\RefundSendOutcome;

final readonly class RefundSendResult
{
    public function __construct(
        public RefundSendOutcome $outcome,
        public ?int $shopwiredRefundId = null,
        public ?string $reason = null,
    ) {}
}
