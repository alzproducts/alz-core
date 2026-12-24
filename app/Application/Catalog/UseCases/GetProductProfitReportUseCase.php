<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Catalog\Enums\ProductProfitReportSortField;
use App\Application\Catalog\Queries\ProductProfitReportQueryParams;
use App\Application\Catalog\Results\ProductProfitReportResult;
use App\Application\Catalog\Results\ProductProfitReportRowDTO;
use App\Application\Contracts\Catalog\ProductProfitReportQueryRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class GetProductProfitReportUseCase
{
    public function __construct(
        private ProductProfitReportQueryRepositoryInterface $reports,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return ProductProfitReportResult<ProductProfitReportRowDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(ProductProfitReportQueryParams $params, ProductProfitReportSortField $sortField): ProductProfitReportResult
    {
        $this->logger->info('Building product profit report', [
            'from' => $params->placedOnLondonDaysInclusive->from->format('Y-m-d'),
            'to' => $params->placedOnLondonDaysInclusive->to->format('Y-m-d'),
            'payment_type' => $params->paymentType->value,
            'sku_count' => \count($params->skus),
            'page' => $params->pagination->page,
            'per_page' => $params->pagination->perPage,
        ]);

        $result = $this->reports->report($params, $sortField);

        $this->logger->info('Built product profit report', [
            'total' => $result->rows->total,
            'returned' => \count($result->rows->items),
        ]);

        return $result;
    }
}
