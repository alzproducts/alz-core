<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Queries\VariationListQueryParams;
use App\Domain\Catalog\Product\ValueObjects\VariationListItem;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\PaginatedList;

interface VariationQueryRepositoryInterface
{
    /**
     * @return PaginatedList<VariationListItem>
     *
     * @throws DatabaseExceptionInterface
     */
    public function paginate(VariationListQueryParams $query): PaginatedList;

    /**
     * Every default supplier name the variation list's supplier filter can match, once each, in alphabetical order.
     *
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    public function defaultSupplierNames(): array;
}
