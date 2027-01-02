<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\OrderRefund\Enums\RefundStep;
use DateTimeImmutable;

final readonly class FailedRefundDTO
{
    public function __construct(
        public string $id,
        public StaffRefundDTO $refund,
        public RefundStep $step,
        public string $reason,
        public DateTimeImmutable $failedAt,
    ) {}
}
