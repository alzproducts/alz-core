<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Mappers;

use App\Application\Linnworks\DTOs\CompositeDefinitionDTO;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Models\CompositeDefinitionModel;

final class CompositeDefinitionMapper
{
    public static function fromModel(CompositeDefinitionModel $model): CompositeDefinitionDTO
    {
        return new CompositeDefinitionDTO(
            packStockItemId: new Guid($model->pack_stock_item_id),
            componentStockItemId: new Guid($model->component_stock_item_id),
            quantity: (float) $model->quantity,
        );
    }

    /**
     * @return array{quantity: float}
     */
    public static function toModelAttributes(CompositeDefinitionDTO $definition): array
    {
        return ['quantity' => $definition->quantity];
    }
}
