<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Traits;

use App\Application\Catalog\Results\ProductProfitFiguresDTO;

trait FormatsProductProfitFiguresTrait
{
    /**
     * @return array<string, int|string|null>
     */
    private static function figures(ProductProfitFiguresDTO $figures): array
    {
        return [
            'orders' => $figures->orders,
            'units' => $figures->units,
            'net_sales' => $figures->netSales->round(2)->toString(),
            'cost' => $figures->cost->round(2)->toString(),
            'absorbed_delivery_estimate' => $figures->absorbedDeliveryEstimate->round(2)->toString(),
            'refunds' => $figures->refunds->round(2)->toString(),
            'ad_spend' => $figures->adSpend->round(2)->toString(),
            'profit' => $figures->profit->round(2)->toString(),
            'margin_pct' => $figures->marginPct === null ? null : \number_format($figures->marginPct, 2, '.', ''),
            'lines_without_cost' => $figures->linesWithoutCost,
        ];
    }
}
