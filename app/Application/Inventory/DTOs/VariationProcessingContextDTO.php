<?php

declare(strict_types=1);

namespace App\Application\Inventory\DTOs;

use App\Application\Inventory\Commands\GenerateVariantSkusCommand;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Inventory\ValueObjects\StockItemFull;

final readonly class VariationProcessingContextDTO
{
    public function __construct(
        public Product $product,
        public StockItemFull $template,
        public GenerateVariantSkusCommand $command,
        public ?Product $standardSignProduct,
    ) {}
}
