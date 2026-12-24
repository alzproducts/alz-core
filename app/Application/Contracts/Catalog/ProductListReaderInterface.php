<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Queries\ProductListQueryParams;
use App\Application\Catalog\Results\ProductListEntryDTO;
use App\Application\Catalog\Results\ProductListPageResult;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MissingRequiredDataException;

interface ProductListReaderInterface
{
    /**
     * @throws DatabaseExceptionInterface
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function page(ProductListQueryParams $query): ProductListPageResult;

    /**
     * @param list<string> $productIds
     * @param list<ProductInclude> $includes
     *
     * @return list<ProductListEntryDTO>
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function rebuild(array $productIds, array $includes): array;
}
