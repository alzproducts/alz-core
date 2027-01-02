<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\OrderRefund\Results\RefundPreviewResult;
use App\Domain\OrderRefund\Enums\RefundAction;
use App\Domain\OrderRefund\Enums\RefundBlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin RefundPreviewResult
 */
final class RefundPreviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var RefundPreviewResult $preview */
        $preview = $this->resource;
        $decision = $preview->assessment?->decision;
        $block = $decision === null ? RefundBlock::OrderNotMatched : $decision->block;

        return [
            'linnworks_refund_id' => $preview->refund->id,
            'amount_pence' => $preview->refund->amount()?->pence,
            'order_external_id' => $preview->order?->externalId,
            'order_reference' => $preview->order?->reference,
            'payment_method' => $preview->assessment?->order->paymentMethod(),
            'refunded_pence' => $preview->assessment?->order->refunded()->pence,
            'remaining_pence' => $preview->assessment?->order->remaining()->pence,
            'action' => ($decision->action ?? RefundAction::Blocked)->value,
            'block' => $block === null ? null : ['code' => $block->value, 'message' => $block->message()],
            'started' => $preview->started === null ? null : new StaffRefundResource($preview->started),
        ];
    }
}
