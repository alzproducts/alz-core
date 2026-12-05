<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

final readonly class ProductListPageResult
{
    /**
     * @param list<ProductListEntryDTO> $entries
     */
    public function __construct(
        public int $total,
        public int $perPage,
        public int $currentPage,
        public string $shape,
        public array $entries,
    ) {}
}
