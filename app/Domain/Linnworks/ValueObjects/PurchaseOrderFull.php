<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\ValueObjects;

final readonly class PurchaseOrderFull
{
    /**
     * @param list<PurchaseOrderAdditionalCost> $additionalCosts
     * @param list<PurchaseOrderDeliveredRecord> $deliveredRecords
     * @param list<PurchaseOrderNote> $notes
     * @param list<PurchaseOrderExtendedProperty> $extendedProperties
     */
    public function __construct(
        public PurchaseOrderCore $core,
        public array $additionalCosts,
        public array $deliveredRecords,
        public array $notes,
        public array $extendedProperties,
    ) {}
}
