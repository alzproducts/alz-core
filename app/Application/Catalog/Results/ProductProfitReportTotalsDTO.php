<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

/**
 * The product profit report's totals over every matched line, not only the page; money as in the rows.
 */
final readonly class ProductProfitReportTotalsDTO
{
    public function __construct(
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
