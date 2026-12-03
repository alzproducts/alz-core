<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

/**
 * One actioned Linnworks refund row (`[Order_Refund]`) of any kind: line, shipping or additional.
 *
 * Every value is Linnworks' own, unchanged; which kinds count against profit is the report's to decide.
 * `amount` is the decimal string Linnworks gives, so no float rounding touches it.
 */
final readonly class LinnworksOrderRefundDTO
{
    public function __construct(
        public string $refundRowId,
        public string $refundHeaderId,
        public Guid $orderId,
        public ?Guid $orderItemRowId,
        public string $amount,
        public DateTimeImmutable $actionDate,
        public int $refundStatus,
        public int $cancellationQuantity,
        public bool $isShippingRefund,
        public bool $isAdditionalRefund,
    ) {}
}
