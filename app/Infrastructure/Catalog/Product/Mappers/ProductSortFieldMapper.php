<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Domain\Catalog\Product\Enums\ProductSortField;

final class ProductSortFieldMapper
{
    public static function toColumn(ProductSortField $field): string
    {
        return match ($field) {
            ProductSortField::CreatedAt => 'shopwired_created_at',
            ProductSortField::UpdatedAt => 'shopwired_updated_at',
            ProductSortField::Title,
            ProductSortField::Price,
            ProductSortField::EffectivePrice,
            ProductSortField::Stock,
            ProductSortField::ProfitMargin => $field->value,
        };
    }
}
