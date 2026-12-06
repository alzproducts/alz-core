<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\Results\ProductProfitReportRowDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin ProductProfitReportRowDTO
 */
final class ProductProfitReportRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var ProductProfitReportRowDTO $row */
        $row = $this->resource;

        return [
            'sku' => $row->sku,
            'title' => $row->title,
            'orders' => $row->orders,
            'units' => $row->units,
            'net_sales' => $row->netSales->format(),
            'cost' => $row->cost->format(),
            'absorbed_delivery_estimate' => $row->absorbedDeliveryEstimate->format(),
            'refunds' => $row->refunds->format(),
            'profit' => $row->profit->format(),
            'margin_pct' => $row->marginPct,
            'lines_without_cost' => $row->linesWithoutCost,
        ];
    }
}
