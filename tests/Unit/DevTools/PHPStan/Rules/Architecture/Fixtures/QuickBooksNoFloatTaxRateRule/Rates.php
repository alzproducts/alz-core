<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Transformers {
    use App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate;
    use App\Domain\ValueObjects\TaxRate;

    final class FloatRates
    {
        public function decimal(TaxRate $rate): float
        {
            return $rate->toDecimal() * 100;
        }

        public function percentage(?TaxRate $rate): ?float
        {
            return $rate?->percentage;
        }

        public function supported(TaxRate $rate, PercentageStub $stub): float
        {
            return $rate->isZero() ? 0.0 : SupportedVatRate::fromTaxRate($rate, 'ref')->value * $stub->percentage;
        }
    }

    final class PercentageStub
    {
        public float $percentage = 1.0;
    }
}

namespace App\Application\Inventory\Services {
    use App\Domain\ValueObjects\TaxRate;

    final class OtherRates
    {
        public function decimal(TaxRate $rate): float
        {
            return $rate->toDecimal() + $rate->percentage;
        }
    }
}
