<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use DateTimeImmutable;

/**
 * One Linnworks return row (`[Order].[OrderReturn]`), every column, each named as its Linnworks column.
 *
 * Every value is Linnworks' own, unchanged; ids are uuid strings validated at parse time.
 */
final readonly class LinnworksOrderReturnDTO
{
    public function __construct(
        public int $pkReturnId,
        public string $rowType,
        public string $returnReference,
        public string $fkOrderId,
        public ?string $fkOrderItemRowId,
        public ?string $channelReason,
        public ?string $channelReasonSec,
        public string $reason,
        public string $category,
        public int $returnQty,
        public ?string $fkReturnLocationId,
        public bool $scrapped,
        public ?int $scrapQty,
        public DateTimeImmutable $lastDate,
        public ?string $fkNewOrderId,
        public ?string $fkNewOrderItemRowId,
        public ?string $fkNewStockItemId,
        public ?int $newQty,
        public ?float $pendingRefundAmount,
        public ?float $additionalCost,
        public ?string $fkRefundRowId,
        public DateTimeImmutable $returnDate,
        public bool $bLogicalDelete,
        public ?int $fkOrderItemBatchId,
        public int $rmaHeaderId,
        public int $statusHeader,
        public ?string $statusTag,
        public bool $actioned,
        public ?DateTimeImmutable $actionedDate,
        public ?string $despatchLocationId,
        public ?int $batchInventoryId,
        public ?string $lastState,
        public ?string $binrackOverride,
    ) {}
}
