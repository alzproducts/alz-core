<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Commands\ProductSortOrderChangeCommand;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface ProductSortOrderQueryRepositoryInterface
{
    /**
     * @return list<ProductSortOrderChangeCommand>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getProductsWithSortOrderDifferences(): array;
}
