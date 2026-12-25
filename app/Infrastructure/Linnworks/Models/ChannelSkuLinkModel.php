<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Models;

use App\Application\Linnworks\DTOs\ChannelSkuLinkDTO;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use App\Infrastructure\Linnworks\Mappers\ChannelSkuLinkMapper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property string|null $stock_item_id
 * @property string $source
 * @property string $sub_source
 * @property string $channel_sku
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<ChannelSkuLinkDTO>
 */
final class ChannelSkuLinkModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'linnworks.channel_sku_links';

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

    public function toDomain(): ChannelSkuLinkDTO
    {
        return ChannelSkuLinkMapper::fromModel($this);
    }

    /**
     * @param ChannelSkuLinkDTO $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        // intentional: every column is part of the upsert key, which the repository adds.
        return [];
    }
}
