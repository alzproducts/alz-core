<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Commands;

use App\Domain\Catalog\Product\Enums\ProductType;
use App\Domain\Catalog\Product\ValueObjects\Gtin;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Inventory\ValueObjects\Weight;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;

final readonly class UpdateBasicProductCommand
{
    public function __construct(
        public Sku|IntId $identifier,
        public ?ProductType $type = null,
        public ?Sku $newSku = null,
        public ?Money $costPrice = null,
        public ?Weight $weight = null,
        public ?Gtin $gtin = null,
    ) {}

    public function hasAnyUpdate(): bool
    {
        return $this->newSku !== null
            || $this->costPrice !== null
            || $this->weight !== null
            || $this->gtin !== null;
    }
}
