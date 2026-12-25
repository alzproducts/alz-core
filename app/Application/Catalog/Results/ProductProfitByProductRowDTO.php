<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

final readonly class ProductProfitByProductRowDTO
{
    /**
     * @param int $skuCount distinct SKUs sold in range; 0 for a product with only ad spend
     */
    public function __construct(
        public int $shopwiredProductId,
        public string $title,
        public int $skuCount,
        public ProductProfitFiguresDTO $figures,
    ) {}
}
