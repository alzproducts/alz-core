<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Shared\Money\ValueObjects\Money;

final readonly class MasterPricing
{
    public ?float $profitMarginPercent;

    public function __construct(
        public Money $price,
        public Money $effectivePrice,
        public ?Money $costPrice,
        ?float $profitMarginPercent,
    ) {
        $this->profitMarginPercent = $costPrice === null ? null : $profitMarginPercent;
    }
}
