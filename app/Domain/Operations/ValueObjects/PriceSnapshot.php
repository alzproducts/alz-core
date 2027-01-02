<?php

declare(strict_types=1);

namespace App\Domain\Operations\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use DateTimeImmutable;

final readonly class PriceSnapshot
{
    public function __construct(
        public Sku $sku,
        public float $basePriceGross,
        public ?float $salePriceGross,
        public float $effectivePriceGross,
        public bool $priceHasTax,
        public DateTimeImmutable $changedAt,
    ) {}
}
