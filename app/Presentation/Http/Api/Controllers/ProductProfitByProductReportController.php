<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\GetProductProfitByProductReportUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Presentation\Http\Api\DTOs\ProductProfitByProductRequestDTO;
use App\Presentation\Http\Api\Resources\ProductProfitByProductRowResource;
use App\Presentation\Http\Api\Traits\BuildsPaginatedResponseTrait;
use App\Presentation\Http\Api\Traits\FormatsProductProfitFiguresTrait;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * @throws DatabaseOperationFailedException
 * @throws DuplicateRecordException
 * @throws ExternalServiceUnavailableException
 * @throws ValidationFailedException
 */
final readonly class ProductProfitByProductReportController
{
    use BuildsPaginatedResponseTrait;
    use FormatsProductProfitFiguresTrait;

    public function __construct(
        private GetProductProfitByProductReportUseCase $getReport,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws ValidationFailedException
     */
    public function __invoke(ProductProfitByProductRequestDTO $data): ResourceCollection
    {
        $report = $this->getReport->execute($data->toQuery(), $data->sortField());

        return $this->paginatedResponse($report->rows, ProductProfitByProductRowResource::class)->additional([
            'row_totals' => self::figures($report->rowTotals),
            'unattributed_ad_spend' => $report->unattributedAdSpend?->round(2)->toString(),
        ]);
    }
}
