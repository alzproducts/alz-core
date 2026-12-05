<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\ProductView;

final readonly class GetProductResult
{
    /**
     * @param list<ProductInclude> $includes
     */
    public function __construct(
        public ProductView $product,
        public array $includes,
    ) {}

    public function hasInclude(ProductInclude $include): bool
    {
        return \in_array($include, $this->includes, true);
    }
}
