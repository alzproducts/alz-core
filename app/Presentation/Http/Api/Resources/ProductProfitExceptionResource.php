<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\Results\ProductProfitExceptionDTO;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin ProductProfitExceptionDTO
 */
final class ProductProfitExceptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var ProductProfitExceptionDTO $exception */
        $exception = $this->resource;

        return [
            'order_reference' => $exception->orderReference,
            'order_external_id' => $exception->orderExternalId,
            'placed_at' => $exception->placedAt->format(DateTimeInterface::ATOM),
            'sku' => $exception->sku,
            'title' => $exception->title,
            'quantity' => $exception->quantity,
            'net_sales' => $exception->netSales->round(2)->toString(),
            'reasons' => \array_column($exception->reasons, 'value'),
        ];
    }
}
