<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

/**
 * One Linnworks return row (`[OrderReturn]`), an exchange included, actioned or not, logically deleted or not.
 *
 * Every value is Linnworks' own, unchanged; `refundRowId` pairs the return with its refund row.
 */
final readonly class LinnworksOrderReturnDTO
{
    public function __construct(
        public int $returnId,
        public Guid $orderId,
        public ?Guid $orderItemRowId,
        public int $returnQuantity,
        public bool $isScrapped,
        public int $scrapQuantity,
        public int $exchangeQuantity,
        public ?Guid $exchangeOrderId,
        public ?Guid $refundRowId,
        public bool $isActioned,
        public ?DateTimeImmutable $actionedDate,
        public DateTimeImmutable $returnDate,
        public ?DateTimeImmutable $lastDate,
        public bool $isLogicallyDeleted,
    ) {}
}
