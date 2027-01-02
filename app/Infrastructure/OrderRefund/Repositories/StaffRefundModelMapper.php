<?php

declare(strict_types=1);

namespace App\Infrastructure\OrderRefund\Repositories;

use App\Application\OrderRefund\DTOs\RefundOrderDTO;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Domain\OrderRefund\Enums\RefundState;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\OrderRefund\ValueObjects\RefundTag;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Persistence\Models\OrderRefund\StaffRefundModel;

final class StaffRefundModelMapper
{
    public static function toDto(StaffRefundModel $row): StaffRefundDTO
    {
        return new StaffRefundDTO(
            id: $row->id,
            tag: new RefundTag($row->linnworks_refund_id),
            linnworksOrderId: new Guid($row->linnworks_order_id),
            order: new RefundOrderDTO($row->order_external_id, $row->order_reference),
            amount: PenceAmount::fromPence($row->amount_pence),
            state: RefundState::from($row->state),
            shopwiredRefundId: $row->shopwired_refund_id,
            queuedAt: $row->queued_at,
            sendingAt: $row->sending_at,
            looks: $row->looks,
            nextLookAt: $row->next_look_at,
            stepsDone: self::stepsDone($row),
        );
    }

    /**
     * @return list<RefundStep>
     */
    private static function stepsDone(StaffRefundModel $row): array
    {
        return \array_values(\array_filter(RefundStep::cases(), static fn(RefundStep $step): bool => match ($step) {
            RefundStep::ShopWired => $row->state === RefundState::Made->value,
            RefundStep::Linnworks => $row->linnworks_actioned_at !== null,
            RefundStep::Status => $row->status_set_at !== null,
            RefundStep::Receipt => $row->receipt_created_at !== null,
        }));
    }
}
