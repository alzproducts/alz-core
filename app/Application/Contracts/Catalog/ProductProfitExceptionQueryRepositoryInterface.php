<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Queries\ProductProfitExceptionsQueryParams;
use App\Application\Catalog\Results\ProductProfitExceptionDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\PaginatedList;

interface ProductProfitExceptionQueryRepositoryInterface
{
    /**
     * @return PaginatedList<ProductProfitExceptionDTO> most recently placed first
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function exceptions(ProductProfitExceptionsQueryParams $params): PaginatedList;
}
