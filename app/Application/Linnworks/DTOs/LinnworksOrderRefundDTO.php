<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use DateTimeImmutable;

/**
 * One Linnworks refund row (`[Order_Refund]`), every column, each named as its Linnworks column, plus its header's
 * actioned flag (null when the refund has no header row).
 *
 * Every value is Linnworks' own, unchanged; which rows count against profit is the report's to decide. `amount` is the
 * decimal string Linnworks gives, so no float rounding touches it; ids are uuid strings validated at parse time.
 */
final readonly class LinnworksOrderRefundDTO
{
    public function __construct(
        public string $pkRefundRowId,
        public string $fkOrderId,
        public ?string $reason,
        public ?string $amount,
        public string $fkBankId,
        public ?string $fkOrderItemId,
        public bool $actioned,
        public bool $accountingExported,
        public DateTimeImmutable $createDate,
        public ?string $refundReference,
        public ?int $cancellationQuantity,
        public ?string $fkOrderItemReturnId,
        public ?DateTimeImmutable $actionDate,
        public ?string $refundStatus,
        public ?string $channelReason,
        public ?string $channelReasonSec,
        public int $retryCount,
        public ?bool $isShippingRefund,
        public ?bool $isAdditionalRefund,
        public bool $isChannelInitiated,
        public ?string $subStatusTag,
        public ?int $fkRefundHeaderId,
        public int $refundedUnit,
        public ?bool $internal,
        public ?bool $ignoredValidation,
        public ?string $reasonCategory,
        public ?string $insufficientRefundTag,
        public ?string $insufficientRefundNote,
        public ?bool $headerActioned,
    ) {}
}
