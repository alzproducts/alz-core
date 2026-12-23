<?php

declare(strict_types=1);

namespace App\Presentation\Http\Checkout\Resources;

use App\Application\Checkout\DTOs\LostBasketDetailsDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin LostBasketDetailsDTO
 */
final class LostBasketDetailsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var LostBasketDetailsDTO $details */
        $details = $this->resource;

        return [
            'status' => $details->status->value,
            'gift_note' => $details->giftNote,
            'delivery_date' => $details->deliveryDate?->format('Y-m-d'),
            'vat_relief_name' => $details->vatReliefName,
        ];
    }
}
