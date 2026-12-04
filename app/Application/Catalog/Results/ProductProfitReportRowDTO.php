<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

/**
 * One SKU's row of the product profit report; money is a 2dp decimal string, net of VAT.
 */
final readonly class ProductProfitReportRowDTO
{
    public function __construct(
        public string $sku,
        public string $title,
        public int $orders,
        public int $units,
        public string $netSales,
        public string $cost,
        public string $absorbedDeliveryEstimate,
        public string $profit,
        public ?string $marginPct,
        public int $linesWithoutCost,
    ) {}
}
