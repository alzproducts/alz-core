<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\MasterPricing;
use App\Domain\Shared\Money\ValueObjects\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MasterPricing::class)]
final class MasterPricingTest extends TestCase
{
    #[Test]
    public function keeps_the_margin_when_a_cost_is_known(): void
    {
        $master = new MasterPricing(
            price: Money::inclusive(20.00),
            effectivePrice: Money::inclusive(18.00),
            costPrice: Money::exclusive(5.00),
            profitMarginPercent: 66.67,
        );

        self::assertSame(66.67, $master->profitMarginPercent);
    }

    #[Test]
    public function drops_the_margin_when_no_cost_is_known(): void
    {
        $master = new MasterPricing(
            price: Money::inclusive(20.00),
            effectivePrice: Money::inclusive(18.00),
            costPrice: null,
            profitMarginPercent: 50.0,
        );

        self::assertNull($master->profitMarginPercent);
    }
}
