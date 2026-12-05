<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\ValueObjects;

final readonly class PurchaseOrderCore
{
    /**
     * @param list<PurchaseOrderItem> $items
     */
    public function __construct(
        public PurchaseOrderHeader $header,
        public int $noteCount,
        public array $items,
    ) {}
}
