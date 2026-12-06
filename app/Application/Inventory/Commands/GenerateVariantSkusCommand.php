<?php

declare(strict_types=1);

namespace App\Application\Inventory\Commands;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\ValueObjects\IntId;

final readonly class GenerateVariantSkusCommand
{
    public function __construct(
        public IntId $productId,
        public Sku $templateSku,
        public bool $copyParentMpn = false,
        public bool $noSupplier = false,
        public bool $isStandardSign = false,
    ) {}
}
