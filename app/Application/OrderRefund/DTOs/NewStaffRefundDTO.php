<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

final readonly class NewStaffRefundDTO
{
    public function __construct(
        public int $linnworksRefundId,
        public Guid $linnworksOrderId,
        public RefundOrderDTO $order,
        public PenceAmount $amount,
        public DateTimeImmutable $queuedAt,
    ) {}
}
