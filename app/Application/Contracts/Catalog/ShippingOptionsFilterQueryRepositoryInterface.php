<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Commands\ProductFilterChangeCommand;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\InvalidEnumValueException;

interface ShippingOptionsFilterQueryRepositoryInterface
{
    /**
     * @return list<ProductFilterChangeCommand>
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidEnumValueException
     */
    public function getProductsWithChangedShippingOptionsFilters(): array;
}
