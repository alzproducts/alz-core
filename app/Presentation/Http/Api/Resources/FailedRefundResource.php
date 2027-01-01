<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\OrderRefund\DTOs\FailedRefundDTO;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin FailedRefundDTO
 */
final class FailedRefundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var FailedRefundDTO $failure */
        $failure = $this->resource;

        return [
            'id' => $failure->id,
            'step' => $failure->step->value,
            'step_label' => $failure->step->label(),
            'reason' => $failure->reason,
            'failed_at' => $failure->failedAt->format(DateTimeInterface::ATOM),
            'refund' => new StaffRefundResource($failure->refund),
        ];
    }
}
