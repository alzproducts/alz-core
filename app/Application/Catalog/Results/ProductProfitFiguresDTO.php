<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\Shared\Money\ValueObjects\DecimalMoney;

/**
 * The figures a product profit report gives each row and its totals.
 */
final readonly class ProductProfitFiguresDTO
{
    public function __construct(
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
