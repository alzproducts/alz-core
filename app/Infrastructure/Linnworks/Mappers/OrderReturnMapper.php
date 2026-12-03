<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Mappers;

use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Models\LinnworksOrderReturnModel;

/**
 * Maps between LinnworksOrderReturnModel (Eloquent) and LinnworksOrderReturnDTO.
 */
final class OrderReturnMapper
{
    public static function fromModel(LinnworksOrderReturnModel $model): LinnworksOrderReturnDTO
    {
        return new LinnworksOrderReturnDTO(
            returnId: $model->linnworks_return_id,
            orderId: new Guid($model->linnworks_order_id),
            orderItemRowId: $model->order_item_row_id === null ? null : new Guid($model->order_item_row_id),
            returnQuantity: $model->return_quantity,
            isScrapped: $model->is_scrapped,
            scrapQuantity: $model->scrap_quantity,
            exchangeQuantity: $model->exchange_quantity,
            exchangeOrderId: $model->exchange_linnworks_order_id === null ? null : new Guid($model->exchange_linnworks_order_id),
            refundRowId: $model->linnworks_refund_row_id,
            actionedDate: $model->actioned_date->toDateTimeImmutable(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function toModelAttributes(LinnworksOrderReturnDTO $return): array
    {
        return [
            'linnworks_order_id' => $return->orderId->value,
            'order_item_row_id' => $return->orderItemRowId?->value,
            'return_quantity' => $return->returnQuantity,
            'is_scrapped' => $return->isScrapped,
            'scrap_quantity' => $return->scrapQuantity,
            'exchange_quantity' => $return->exchangeQuantity,
            'exchange_linnworks_order_id' => $return->exchangeOrderId?->value,
            'linnworks_refund_row_id' => $return->refundRowId,
            'actioned_date' => $return->actionedDate,
        ];
    }
}
