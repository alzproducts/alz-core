<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\ValueObjects;

use App\Domain\ValueObjects\Guid;

final readonly class PurchaseOrderExtendedProperty
{
    public function __construct(
        public ?int $rowId,
        public ?Guid $purchaseId,
        public ?string $addedDateTime,
        public ?string $username,
        public string $propertyName,
        public string $propertyValue,
    ) {}
}
