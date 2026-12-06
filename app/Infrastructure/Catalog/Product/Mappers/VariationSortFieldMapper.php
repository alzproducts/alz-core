<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Mappers;

use App\Domain\Catalog\Product\Enums\VariationSortField;

final class VariationSortFieldMapper
{
    /**
     * @return literal-string
     */
    public static function toColumn(VariationSortField $field): string
    {
        return match ($field) {
            VariationSortField::Price,
            VariationSortField::EffectivePrice,
            VariationSortField::ProfitMargin => $field->value,
            VariationSortField::Stock => 'available_stock',
            VariationSortField::CreatedAt => 'created_at',
            VariationSortField::UpdatedAt => 'updated_at',
            VariationSortField::Popularity => 'popularity_rank',
        };
    }
}
