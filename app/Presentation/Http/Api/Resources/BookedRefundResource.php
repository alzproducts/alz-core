<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\OrderRefund\Results\PendingRefundResult;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin PendingRefundResult
 */
final class BookedRefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var PendingRefundResult $booked */
        $booked = $this->resource;

        return [
            'linnworks_refund_id' => $booked->refund->id,
            'booked_at' => $booked->refund->createdAt->format(DateTimeInterface::ATOM),
            'amount_pence' => $booked->refund->amount()?->pence,
            'order_external_id' => $booked->order?->externalId,
            'order_reference' => $booked->order?->reference,
            'started' => $booked->started === null ? null : new StaffRefundResource($booked->started),
        ];
    }
}
