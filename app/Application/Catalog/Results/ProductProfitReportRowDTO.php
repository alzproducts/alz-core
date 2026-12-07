<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\Shared\Money\ValueObjects\DecimalMoney;

final readonly class ProductProfitReportRowDTO
{
    public function __construct(
        public string $sku,
        public string $title,
        public int $orders,
        public int $units,
        public DecimalMoney $netSales,
        public DecimalMoney $cost,
        public DecimalMoney $absorbedDeliveryEstimate,
        public DecimalMoney $refunds,
        public DecimalMoney $adSpend,
        public DecimalMoney $profit,
        public ?float $marginPct,
        public int $linesWithoutCost,
    ) {}
}
