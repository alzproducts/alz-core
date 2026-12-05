<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Commands;

use App\Domain\Catalog\Product\ValueObjects\Gtin;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\TaxRate;
use Webmozart\Assert\Assert;

final readonly class AddInventoryItemCommand
{
    public function __construct(
        public Sku $sku,
        public string $title,
        public Money $retailPrice,
        public ?Money $purchasePrice,
        public TaxRate $taxRate,
        public ?Gtin $barcode = null,
        public ?string $mpn = null,
    ) {
        Assert::notEmpty(\mb_trim($title), 'Title cannot be empty');
    }
}
