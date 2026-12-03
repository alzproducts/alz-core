<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

/**
 * One Linnworks refund row (`[Order_Refund]`) of any kind (line, shipping or additional), actioned or not.
 *
 * Every value is Linnworks' own, unchanged; which rows count against profit is the report's to decide.
 * `amount` is the decimal string Linnworks gives, so no float rounding touches it.
 */
final readonly class LinnworksOrderRefundDTO
{
    public function __construct(
        public Guid $refundRowId,
        public int $refundHeaderId,
        public Guid $orderId,
        public ?Guid $orderItemRowId,
        public ?Guid $orderItemReturnId,
        public string $amount,
        public DateTimeImmutable $createDate,
        public ?DateTimeImmutable $actionDate,
        public int $refundStatus,
        public int $cancellationQuantity,
        public bool $isShippingRefund,
        public bool $isAdditionalRefund,
        public bool $isActioned,
        public bool $isHeaderActioned,
    ) {}
}
