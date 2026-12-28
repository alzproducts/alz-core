<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

final readonly class ProductProfitReportRowDTO
{
    /**
     * @param int $shopwiredProductId the product of the SKU's latest sale line, or its product in the shop when unsold
     */
    public function __construct(
        public string $sku,
        public string $title,
        public int $shopwiredProductId,
        public ProductProfitFiguresDTO $figures,
    ) {}
}
