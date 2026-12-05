<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use DateTimeImmutable;

final readonly class StockStatus
{
    public function __construct(
        public ?string $discontinued,
        public ?DateTimeImmutable $preorderDate,
        public ?string $otherStockStatus,
    ) {}
}
