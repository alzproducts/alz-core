<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooks;

use App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate;
use App\Domain\QuickBooks\OrderSync\Exceptions\UnsupportedVatRateException;
use App\Domain\QuickBooks\OrderSync\ValueObjects\NetLinePrice;
use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use App\Domain\ValueObjects\TaxRate;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Money\ExactNumber;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

#[CoversNothing]
final class NetLinePriceProperties extends AbstractPropertyTestCase
{
    #[Test]
    public function net_plus_vat_is_within_a_penny_of_gross(): void
    {
        $this->property(
            static function (int $grossPence, int $quantity, int $ratePercent): void {
                $rate = SupportedVatRate::from($ratePercent);
                $line = self::line($grossPence, $quantity, $rate);

                $invoiced = Pence::of($line->amount) + Pence::of($rate->vatOn($line->amount));

                self::assertEqualsWithDelta($grossPence * $quantity, $invoiced, 1);
            },
            WholeNumber::between(0, 1_000_000),
            WholeNumber::between(1, 1000),
            Generators::elements(0, 20),
        );
    }

    #[Test]
    public function the_line_amount_is_the_unit_price_times_the_quantity(): void
    {
        $this->property(
            static function (int $grossPence, int $quantity, int $ratePercent): void {
                $line = self::line($grossPence, $quantity, SupportedVatRate::from($ratePercent));

                $exact = ExactNumber::of($line->unitPrice)->mul($quantity);

                self::assertSame(0, $exact->round(2)->compare(ExactNumber::of($line->amount)));
            },
            WholeNumber::between(0, 1_000_000),
            WholeNumber::between(1, 1000),
            Generators::elements(0, 20),
        );
    }

    #[Test]
    public function standard_vat_is_a_fifth_rounded_half_up(): void
    {
        $this->property(
            static function (int $netPence): void {
                $net = Pence::toMoney($netPence);

                self::assertSame(\intdiv($netPence * 2 + 5, 10), Pence::of(SupportedVatRate::Standard->vatOn($net)));
                self::assertSame(0, Pence::of(SupportedVatRate::Zero->vatOn($net)));
            },
            WholeNumber::between(0, 100_000_000),
        );
    }

    #[Test]
    public function only_a_rate_of_exactly_zero_or_twenty_is_supported(): void
    {
        $this->property(
            static function (int $hundredths): void {
                $expected = match ($hundredths) {
                    0 => SupportedVatRate::Zero,
                    2000 => SupportedVatRate::Standard,
                    default => null,
                };

                try {
                    $rate = SupportedVatRate::fromTaxRate(TaxRate::fromPercentage($hundredths / 100), 'REF');
                } catch (UnsupportedVatRateException) {
                    $rate = null;
                }

                self::assertSame($expected, $rate);
            },
            Generators::oneOf(Generators::elements(0, 2000, 1999, 2001), WholeNumber::between(0, 10_000)),
        );
    }

    /**
     * A line as ShopWired sends it: a gross price in whole pence, split into net and VAT at six decimal places.
     */
    private static function line(int $grossPence, int $quantity, SupportedVatRate $rate): NetLinePrice
    {
        $grossMillionths = $grossPence * 10_000;
        $vatMillionths = $rate === SupportedVatRate::Standard ? \intdiv($grossMillionths, 6) : 0;

        return NetLinePrice::fromGross(
            self::millionths($grossMillionths - $vatMillionths),
            self::millionths($vatMillionths),
            $rate,
            $quantity,
        );
    }

    private static function millionths(int $amount): DecimalMoney
    {
        return DecimalMoney::fromString(\bcdiv((string) $amount, '1000000', 6));
    }
}
