<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Mappers;

use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Models\LinnworksOrderRefundModel;

/**
 * Maps between LinnworksOrderRefundModel (Eloquent) and LinnworksOrderRefundDTO.
 */
final class OrderRefundMapper
{
    public static function fromModel(LinnworksOrderRefundModel $model): LinnworksOrderRefundDTO
    {
        return new LinnworksOrderRefundDTO(
            refundRowId: new Guid($model->linnworks_refund_row_id),
            refundHeaderId: $model->linnworks_refund_header_id,
            orderId: new Guid($model->linnworks_order_id),
            orderItemRowId: $model->order_item_row_id === null ? null : new Guid($model->order_item_row_id),
            orderItemReturnId: $model->order_item_return_id === null ? null : new Guid($model->order_item_return_id),
            amount: $model->amount,
            createDate: $model->create_date->toDateTimeImmutable(),
            actionDate: $model->action_date?->toDateTimeImmutable(),
            refundStatus: $model->refund_status,
            cancellationQuantity: $model->cancellation_quantity,
            isShippingRefund: $model->is_shipping_refund,
            isAdditionalRefund: $model->is_additional_refund,
            isActioned: $model->is_actioned,
            isHeaderActioned: $model->is_header_actioned,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function toModelAttributes(LinnworksOrderRefundDTO $refund): array
    {
        return [
            'linnworks_refund_header_id' => $refund->refundHeaderId,
            'linnworks_order_id' => $refund->orderId->value,
            'order_item_row_id' => $refund->orderItemRowId?->value,
            'order_item_return_id' => $refund->orderItemReturnId?->value,
            'amount' => $refund->amount,
            'create_date' => $refund->createDate,
            'action_date' => $refund->actionDate,
            'refund_status' => $refund->refundStatus,
            'cancellation_quantity' => $refund->cancellationQuantity,
            'is_shipping_refund' => $refund->isShippingRefund,
            'is_additional_refund' => $refund->isAdditionalRefund,
            'is_actioned' => $refund->isActioned,
            'is_header_actioned' => $refund->isHeaderActioned,
        ];
    }
}
