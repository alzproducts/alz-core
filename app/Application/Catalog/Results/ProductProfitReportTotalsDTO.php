<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\Shared\Money\ValueObjects\SignedMoney;

final readonly class ProductProfitReportTotalsDTO
{
    public function __construct(
        public int $orders,
        public int $units,
        public SignedMoney $netSales,
        public SignedMoney $cost,
        public SignedMoney $absorbedDeliveryEstimate,
        public SignedMoney $refunds,
        public SignedMoney $profit,
        public ?string $marginPct,
        public int $linesWithoutCost,
    ) {}
}
