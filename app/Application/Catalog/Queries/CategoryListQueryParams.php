<?php

declare(strict_types=1);

namespace App\Application\Catalog\Queries;

use App\Domain\Catalog\Category\Enums\CategoryInclude;

final readonly class CategoryListQueryParams
{
    /**
     * @param list<CategoryInclude> $includes
     */
    public function __construct(
        public array $includes = [],
        public bool $includeInactive = false,
        public ?bool $isMainCategory = null,
    ) {}
}
