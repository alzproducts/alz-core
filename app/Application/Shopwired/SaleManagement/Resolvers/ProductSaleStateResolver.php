<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\Resolvers;

use App\Application\Shopwired\SaleManagement\Results\ProductSaleStateResult;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\ValueObjects\IntId;

final readonly class ProductSaleStateResolver
{
    public function __construct(
        private int $saleCategoryId,
    ) {}

    public function evaluate(ProductView $view): ProductSaleStateResult
    {
        $shouldBeOnSale = $view->hasAnySale;
        $isInSaleCategory = $view->isInCategory(IntId::from($this->saleCategoryId));

        return new ProductSaleStateResult(
            productId: $view->id,
            shouldBeOnSale: $shouldBeOnSale,
            needsAddToSale: $shouldBeOnSale && ! $isInSaleCategory,
            needsRemoveFromSale: ! $shouldBeOnSale && $isInSaleCategory,
        );
    }
}
