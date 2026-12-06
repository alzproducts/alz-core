<?php

declare(strict_types=1);

namespace App\Domain\Inventory\ValueObjects;

use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;

final readonly class SupplierLinkParams
{
    public function __construct(
        public Guid $supplierId,
        public ?Money $purchasePrice,
        public ?string $supplierCode = null,
        public bool $isDefault = false,
    ) {}
}
