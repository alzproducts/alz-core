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
            'net_sales' => $row->netSales->round(2)->toString(),
            'cost' => $row->cost->round(2)->toString(),
            'absorbed_delivery_estimate' => $row->absorbedDeliveryEstimate->round(2)->toString(),
            'refunds' => $row->refunds->round(2)->toString(),
            'ad_spend' => $row->adSpend->round(2)->toString(),
            'profit' => $row->profit->round(2)->toString(),
            'margin_pct' => $row->marginPct === null ? null : \number_format($row->marginPct, 2, '.', ''),
            'lines_without_cost' => $row->linesWithoutCost,
        ];
    }
}
