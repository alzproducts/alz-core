<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Catalog\Filters\ValueObjects\FilterGroupDefinition;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property int $external_id
 * @property string $title
 * @property int $option_no
 * @property int $sort_order
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<FilterGroupDefinition>
 */
final class FilterGroupDefinitionModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'shopwired.filter_groups';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'option_no' => 'integer',
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function toDomain(): FilterGroupDefinition
    {
        return new FilterGroupDefinition(
            id: $this->external_id,
            title: $this->title,
            optionNo: $this->option_no,
            sortOrder: $this->sort_order,
        );
    }

    /**
     * @param FilterGroupDefinition $entity
     *
     * @return array{title: string, option_no: int, sort_order: int}
     */
    public static function fromDomainAttributes(object $entity): array
    {
        /** @var FilterGroupDefinition $entity */
        return [
            'title' => $entity->title,
            'option_no' => $entity->optionNo,
            'sort_order' => $entity->sortOrder,
        ];
    }
}
