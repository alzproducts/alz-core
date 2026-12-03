<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use DateTimeImmutable;

/**
 * One Linnworks refund header row (`[Order].[Order_Refund_Header]`), every column, each named as its Linnworks column.
 *
 * Every value is Linnworks' own, unchanged; `amount` is the decimal string Linnworks gives.
 */
final readonly class LinnworksOrderRefundHeaderDTO
{
    public function __construct(
        public int $pkRefundHeaderId,
        public string $fkOrderId,
        public DateTimeImmutable $createdDate,
        public ?DateTimeImmutable $lastActionedDate,
        public int $numOrderId,
        public string $orderSource,
        public string $orderSubSource,
        public int $status,
        public ?string $subStatus,
        public ?string $externalReference,
        public bool $actioned,
        public ?string $amount,
        public ?string $currency,
        public ?bool $channelInitiated,
    ) {}
}
