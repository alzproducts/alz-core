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
use App\Presentation\Http\Api\Traits\FormatsProductProfitFiguresTrait;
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
    use FormatsProductProfitFiguresTrait;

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
        $report = $this->getReport->execute($data->toQuery(), $data->sortField());

        return $this->paginatedResponse($report->rows, ProductProfitReportRowResource::class)->additional([
            'row_totals' => self::figures($report->rowTotals),
            'unattributed_ad_spend' => $report->unattributedAdSpend?->round(2)->toString(),
        ]);
    }
}
