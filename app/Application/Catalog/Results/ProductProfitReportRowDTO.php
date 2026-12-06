<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\Shared\Money\ValueObjects\SignedMoney;

final readonly class ProductProfitReportRowDTO
{
    public function __construct(
        public string $sku,
        public string $title,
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
