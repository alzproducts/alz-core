<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Models;

use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use App\Infrastructure\Linnworks\Mappers\OrderRelationMapper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Eloquent model for linnworks.order_relations, the mirror of Linnworks' [order_relation] table.
 *
 * @property string $id Internal UUID
 * @property string $linnworks_relation_id Linnworks pkRowId
 * @property string $parent_linnworks_order_id
 * @property string $child_linnworks_order_id
 * @property string $link_type Linnworks LinkType, as given
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<LinnworksOrderRelationDTO>
 */
final class LinnworksOrderRelationModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'linnworks.order_relations';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function toDomain(): LinnworksOrderRelationDTO
    {
        return OrderRelationMapper::fromModel($this);
    }

    /**
     * @param LinnworksOrderRelationDTO $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        return OrderRelationMapper::toModelAttributes($entity);
    }
}
