<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

final readonly class ProductProfitReportTotalsDTO
{
    public function __construct(
        public int $orders,
        public int $units,
        public string $netSales,
        public string $cost,
        public string $absorbedDeliveryEstimate,
        public string $refunds,
        public string $profit,
        public ?string $marginPct,
        public int $linesWithoutCost,
    ) {}
}
