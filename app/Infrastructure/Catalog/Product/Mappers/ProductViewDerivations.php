<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Domain\Catalog\Product\ValueObjects\ProductSupplier;
use App\Domain\Catalog\Product\ValueObjects\ProductVariationView;

final class ProductViewDerivations
{
    /**
     * @param list<ProductVariationView>|null $variations
     */
    public static function defaultSupplier(bool $hasStockItem, ?ProductSupplier $stockItemDefault, ?array $variations): ?ProductSupplier
    {
        if ($hasStockItem) {
            return $stockItemDefault;
        }

        return $variations !== null ? ProductVariationView::commonDefaultSupplier($variations) : null;
    }
}
