<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Application\Catalog\Enums\ProductProfitExceptionReason;
use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use DateTimeImmutable;

final readonly class ProductProfitExceptionDTO
{
    /**
     * @param int $quantity units sold, before returns
     * @param DecimalMoney $netSales net sales as sold, before returns
     * @param non-empty-list<ProductProfitExceptionReason> $reasons
     */
    public function __construct(
        public int $orderReference,
        public int $orderExternalId,
        public DateTimeImmutable $placedAt,
        public string $sku,
        public string $title,
        public int $quantity,
        public DecimalMoney $netSales,
        public array $reasons,
    ) {}
}
