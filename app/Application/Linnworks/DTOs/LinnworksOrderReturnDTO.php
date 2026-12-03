<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

/**
 * One actioned Linnworks return row (`[OrderReturn]`), an exchange included.
 *
 * Every value is Linnworks' own, unchanged; `refundRowId` pairs the return with its refund row, in the same text form.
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
        public ?string $refundRowId,
        public DateTimeImmutable $actionedDate,
    ) {}
}
