<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Domain\Catalog\Product\Enums\ProductSortField;

final class ProductSortFieldMapper
{
    /**
     * @return literal-string
     */
    public static function toColumn(ProductSortField $field): string
    {
        return match ($field) {
            ProductSortField::CreatedAt => 'shopwired_created_at',
            ProductSortField::UpdatedAt => 'shopwired_updated_at',
            ProductSortField::Title => 'title',
            ProductSortField::Price => 'displayed_price',
            ProductSortField::EffectivePrice => 'displayed_effective_price',
            ProductSortField::Stock => 'displayed_available_stock',
            ProductSortField::ProfitMargin => 'displayed_profit_margin',
        };
    }
}
