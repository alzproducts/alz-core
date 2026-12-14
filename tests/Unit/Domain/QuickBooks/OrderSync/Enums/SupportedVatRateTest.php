<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\QuickBooks\OrderSync\Enums;

use App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate;
use App\Domain\QuickBooks\OrderSync\Exceptions\UnsupportedVatRateException;
use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use App\Domain\ValueObjects\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SupportedVatRate::class)]
final class SupportedVatRateTest extends TestCase
{
    /**
     * @return iterable<string, array{float, SupportedVatRate}>
     */
    public static function supportedRates(): iterable
    {
        yield '20' => [20, SupportedVatRate::Standard];
        yield '20.0' => [20.0, SupportedVatRate::Standard];
        yield '0' => [0, SupportedVatRate::Zero];
        yield '0.0' => [0.0, SupportedVatRate::Zero];
    }

    #[Test]
    #[DataProvider('supportedRates')]
    public function it_matches_a_supported_rate_by_percentage(float $percentage, SupportedVatRate $expected): void
    {
        self::assertSame($expected, SupportedVatRate::fromTaxRate(TaxRate::fromPercentage($percentage), '10042'));
    }

    /**
     * @return iterable<string, array{float|null}>
     */
    public static function unsupportedRates(): iterable
    {
        yield 'fractional' => [20.5];
        yield 'tiny fraction above standard' => [20.0001];
        yield 'tiny fraction above zero' => [0.0001];
        yield 'other whole rate' => [5.0];
        yield 'old standard rate' => [17.5];
        yield 'null' => [null];
    }

    #[Test]
    #[DataProvider('unsupportedRates')]
    public function it_throws_for_an_unsupported_rate_with_the_order_and_rate(?float $percentage): void
    {
        $rate = $percentage === null ? null : TaxRate::fromPercentage($percentage);

        try {
            SupportedVatRate::fromTaxRate($rate, '10042');
        } catch (UnsupportedVatRateException $exception) {
            self::assertSame(['order_reference' => '10042', 'rate' => $percentage], $exception->context());

            return;
        }

        self::fail('Expected an unsupported VAT rate exception');
    }

    #[Test]
    public function it_computes_standard_vat_rounded_half_away_from_zero_to_pence(): void
    {
        // 10.03 × 20% = 2.006, which rounds up to 2.01 at two decimal places.
        $vat = SupportedVatRate::Standard->vatOn(DecimalMoney::fromString('10.03'));

        self::assertSame('2.01', $vat->toString());
    }

    #[Test]
    public function it_computes_no_vat_at_the_zero_rate(): void
    {
        $vat = SupportedVatRate::Zero->vatOn(DecimalMoney::fromString('10.03'));

        self::assertSame(0, $vat->compare(DecimalMoney::fromString('0')));
    }

    #[Test]
    public function it_gives_the_gross_multiplier_for_each_rate(): void
    {
        self::assertSame('1.20', SupportedVatRate::Standard->multiplier()->toString());
        self::assertSame('1.00', SupportedVatRate::Zero->multiplier()->toString());
    }
}
