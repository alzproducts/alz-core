<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Enums\ProductProfitByProductSortField;
use App\Application\Catalog\Enums\ProductProfitReportSortField;
use App\Application\Catalog\Queries\ProductProfitReportQueryParams;
use App\Application\Catalog\Results\ProductProfitByProductRowDTO;
use App\Application\Catalog\Results\ProductProfitReportResult;
use App\Application\Catalog\Results\ProductProfitReportRowDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

interface ProductProfitReportQueryRepositoryInterface
{
    /**
     * @return ProductProfitReportResult<ProductProfitReportRowDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function report(ProductProfitReportQueryParams $params, ProductProfitReportSortField $sortField): ProductProfitReportResult;

    /**
     * @return ProductProfitReportResult<ProductProfitByProductRowDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function reportByProduct(ProductProfitReportQueryParams $params, ProductProfitByProductSortField $sortField): ProductProfitReportResult;
}
