<?php

declare(strict_types=1);

namespace App\Application\Catalog\Queries;

use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\ValueObjects\IntId;

final readonly class ProductDetailQueryParams
{
    /**
     * @param list<ProductInclude> $includes
     */
    public function __construct(
        public IntId $productId,
        public array $includes = [],
    ) {}
}
