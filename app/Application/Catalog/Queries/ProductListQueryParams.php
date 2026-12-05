<?php

declare(strict_types=1);

namespace App\Application\Catalog\Queries;

use App\Domain\Catalog\Product\Enums\ProductFilterField;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\Enums\ProductSortField;
use App\Domain\Shared\Pagination\Enums\SortDirection;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;

final readonly class ProductListQueryParams
{
    /**
     * @param list<ProductInclude> $includes
     * @param array<value-of<ProductFilterField>, mixed> $filters
     */
    public function __construct(
        public PageRequest $pagination,
        public array $includes = [],
        public ?ProductSortField $sortField = null,
        public SortDirection $sortDirection = SortDirection::Asc,
        public array $filters = [],
    ) {}

    /**
     * @param list<ProductInclude> $includes
     */
    public static function active(PageRequest $pagination, array $includes = []): self
    {
        return new self(
            pagination: $pagination,
            includes: $includes,
            sortField: ProductSortField::Title,
            sortDirection: SortDirection::Asc,
            filters: [ProductFilterField::IsActive->value => true],
        );
    }

    public function hasInclude(ProductInclude $include): bool
    {
        return \in_array($include, $this->includes, true);
    }
}
