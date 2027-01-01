<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Domain\OrderRefund\Enums\RefundStep;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin StaffRefundDTO
 */
final class StaffRefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var StaffRefundDTO $refund */
        $refund = $this->resource;

        return [
            'id' => $refund->id,
            'linnworks_refund_id' => $refund->tag->linnworksRefundId,
            'order_external_id' => $refund->order->externalId,
            'order_reference' => $refund->order->reference,
            'amount_pence' => $refund->amount->pence,
            'state' => $refund->state->value,
            'steps_done' => \array_map(static fn(RefundStep $step): string => $step->value, $refund->stepsDone),
            'queued_at' => $refund->queuedAt->format(DateTimeInterface::ATOM),
        ];
    }
}
