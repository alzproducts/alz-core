<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Mappers;

use App\Domain\Inventory\ValueObjects\StockItemExtendedProperty;
use App\Infrastructure\Linnworks\Models\StockItemExtendedPropertyModel;
use Carbon\CarbonImmutable;

final class StockItemExtendedPropertyMapper
{
    public static function fromModel(StockItemExtendedPropertyModel $model): StockItemExtendedProperty
    {
        return new StockItemExtendedProperty(
            rowId: $model->pk_row_id,
            name: $model->property_name,
            value: $model->property_value,
            type: $model->property_type,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function toModelAttributes(StockItemExtendedProperty $property): array
    {
        $now = CarbonImmutable::now();

        return [
            'pk_row_id' => $property->rowId,
            'property_name' => $property->name,
            'property_value' => $property->value,
            'property_type' => $property->type,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
