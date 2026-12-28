<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Mappers;

use App\Application\Linnworks\DTOs\ChannelSkuLinkDTO;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Models\ChannelSkuLinkModel;

final class ChannelSkuLinkMapper
{
    public static function fromModel(ChannelSkuLinkModel $model): ChannelSkuLinkDTO
    {
        return new ChannelSkuLinkDTO(
            stockItemId: $model->stock_item_id === null ? null : new Guid($model->stock_item_id),
            source: $model->source,
            subSource: $model->sub_source,
            channelSku: $model->channel_sku,
        );
    }
}
