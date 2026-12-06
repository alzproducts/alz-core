<?php

declare(strict_types=1);

namespace App\Application\Inventory\Params;

use App\Domain\Catalog\Product\ValueObjects\Gtin;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\TaxRate;

final readonly class CreateStockItemParams
{
    /**
     * @param array<string, string> $extendedProperties
     */
    public function __construct(
        public Guid $categoryId,
        public string $title,
        public Money $retailPrice,
        public TaxRate $taxRate,
        public ?Guid $supplierId = null,
        public ?Money $purchasePrice = null,
        public ?Gtin $barcode = null,
        public ?string $mpn = null,
        public ?string $supplierCode = null,
        public array $extendedProperties = [],
        public ?string $imageUrl = null,
    ) {}
}
