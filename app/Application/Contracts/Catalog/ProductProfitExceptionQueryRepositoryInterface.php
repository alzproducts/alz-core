<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Queries\ProductProfitExceptionsQueryParams;
use App\Application\Catalog\Results\ProductProfitExceptionDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\PaginatedList;

interface ProductProfitExceptionQueryRepositoryInterface
{
    /**
     * @return PaginatedList<ProductProfitExceptionDTO> most recently placed first
     *
     * @throws DatabaseExceptionInterface
     */
    public function exceptions(ProductProfitExceptionsQueryParams $params): PaginatedList;
}
