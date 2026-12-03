<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Mappers;

use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Models\LinnworksOrderRelationModel;

/**
 * Maps between LinnworksOrderRelationModel (Eloquent) and LinnworksOrderRelationDTO.
 */
final class OrderRelationMapper
{
    public static function fromModel(LinnworksOrderRelationModel $model): LinnworksOrderRelationDTO
    {
        return new LinnworksOrderRelationDTO(
            relationId: new Guid($model->linnworks_relation_id),
            parentOrderId: new Guid($model->parent_linnworks_order_id),
            childOrderId: new Guid($model->child_linnworks_order_id),
            linkType: $model->link_type,
        );
    }

    /**
     * @return array{parent_linnworks_order_id: string, child_linnworks_order_id: string, link_type: string}
     */
    public static function toModelAttributes(LinnworksOrderRelationDTO $relation): array
    {
        return [
            'parent_linnworks_order_id' => $relation->parentOrderId->value,
            'child_linnworks_order_id' => $relation->childOrderId->value,
            'link_type' => $relation->linkType,
        ];
    }
}
