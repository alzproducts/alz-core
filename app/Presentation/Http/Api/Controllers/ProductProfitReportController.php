<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\GetProductProfitReportUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Presentation\Http\Api\DTOs\ProductProfitReportRequestDTO;
use App\Presentation\Http\Api\Resources\ProductProfitReportRowResource;
use App\Presentation\Http\Api\Traits\BuildsPaginatedResponseTrait;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * @throws DatabaseOperationFailedException
 * @throws DuplicateRecordException
 * @throws ExternalServiceUnavailableException
 * @throws ValidationFailedException
 */
final readonly class ProductProfitReportController
{
    use BuildsPaginatedResponseTrait;

    public function __construct(
        private GetProductProfitReportUseCase $getReport,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws ValidationFailedException
     */
    public function __invoke(ProductProfitReportRequestDTO $data): ResourceCollection
    {
        $report = $this->getReport->execute($data->toQuery());
        $totals = $report->rowTotals;

        return $this->paginatedResponse($report->rows, ProductProfitReportRowResource::class)->additional([
            'row_totals' => [
                'orders' => $totals->orders,
                'units' => $totals->units,
                'net_sales' => $totals->netSales->round(2)->toString(),
                'cost' => $totals->cost->round(2)->toString(),
                'absorbed_delivery_estimate' => $totals->absorbedDeliveryEstimate->round(2)->toString(),
                'refunds' => $totals->refunds->round(2)->toString(),
                'ad_spend' => $totals->adSpend->round(2)->toString(),
                'profit' => $totals->profit->round(2)->toString(),
                'margin_pct' => $totals->marginPct === null ? null : \number_format($totals->marginPct, 2, '.', ''),
                'lines_without_cost' => $totals->linesWithoutCost,
            ],
            'unattributed_ad_spend' => $report->unattributedAdSpend?->round(2)->toString(),
        ]);
    }
}
