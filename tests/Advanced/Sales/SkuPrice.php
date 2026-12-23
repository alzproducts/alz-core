<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

final readonly class SkuPrice
{
    /**
     * @param float|null $base null on a variation that takes its parent's base price
     * @param float|null $sale null when never set; 0.0 when cleared, which stops a variation taking its parent's sale price
     */
    public function __construct(
        public ?float $base,
        public ?float $sale = null,
    ) {}
}
