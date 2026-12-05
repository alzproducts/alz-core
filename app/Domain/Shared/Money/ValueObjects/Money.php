<?php

declare(strict_types=1);

namespace App\Domain\Shared\Money\ValueObjects;

use App\Domain\ValueObjects\TaxRate;
use App\Domain\ValueObjects\TaxType;
use Webmozart\Assert\Assert;

final readonly class Money
{
    private const int DEFAULT_PRECISION = 2;

    private function __construct(
        private float $amount,
        public TaxType $taxType,
        public string $currency = 'GBP',
    ) {
        Assert::greaterThanEq($amount, 0, 'Money amount cannot be negative');
    }

    public static function inclusive(float $amount, string $currency = 'GBP', ?int $precision = self::DEFAULT_PRECISION): self
    {
        $rounded = $precision !== null ? \round($amount, $precision) : $amount;

        return new self($rounded, TaxType::Inclusive, $currency);
    }

    public static function inclusiveFromString(string $amount, string $currency = 'GBP'): self
    {
        Assert::numeric($amount, 'Money amount string must be numeric');

        return new self((float) $amount, TaxType::Inclusive, $currency);
    }

    public static function exclusive(float $amount, string $currency = 'GBP', ?int $precision = self::DEFAULT_PRECISION): self
    {
        $rounded = $precision !== null ? \round($amount, $precision) : $amount;

        return new self($rounded, TaxType::Exclusive, $currency);
    }

    public static function exclusiveFromString(string $amount, string $currency = 'GBP'): self
    {
        Assert::numeric($amount, 'Money amount string must be numeric');

        return new self((float) $amount, TaxType::Exclusive, $currency);
    }

    public static function zeroRated(float $amount, string $currency = 'GBP', ?int $precision = self::DEFAULT_PRECISION): self
    {
        $rounded = $precision !== null ? \round($amount, $precision) : $amount;

        return new self($rounded, TaxType::ZeroRated, $currency);
    }

    public function toGross(?TaxRate $taxRate = null, ?int $precision = self::DEFAULT_PRECISION): float
    {
        $rate = $taxRate ?? TaxRate::standard();

        $result = match ($this->taxType) {
            TaxType::Inclusive => $this->amount,
            TaxType::Exclusive => $this->amount * (1 + $rate->toDecimal()),
            TaxType::ZeroRated => $this->amount,
        };

        return $precision !== null ? \round($result, $precision) : $result;
    }

    public function toNet(?TaxRate $taxRate = null, ?int $precision = self::DEFAULT_PRECISION): float
    {
        $rate = $taxRate ?? TaxRate::standard();

        $result = match ($this->taxType) {
            TaxType::Inclusive => $this->amount / (1 + $rate->toDecimal()),
            TaxType::Exclusive => $this->amount,
            TaxType::ZeroRated => $this->amount,
        };

        return $precision !== null ? \round($result, $precision) : $result;
    }

    public function formatNet(int $decimals = 2, string $decimalSep = '.', string $thousandsSep = ''): string
    {
        return \number_format($this->toNet(precision: $decimals), $decimals, $decimalSep, $thousandsSep);
    }

    public function formatGross(int $decimals = 2, string $decimalSep = '.', string $thousandsSep = ''): string
    {
        return \number_format($this->toGross(precision: $decimals), $decimals, $decimalSep, $thousandsSep);
    }

    public function amountEquals(self $other): bool
    {
        return $this->amount === $other->amount && $this->currency === $other->currency;
    }

    public function roundedNetEquals(self $other): bool
    {
        return $this->toNet() === $other->toNet();
    }

    public static function nonZeroOrNull(?float $amount, TaxType $taxType, string $currency = 'GBP', ?int $precision = self::DEFAULT_PRECISION): ?self
    {
        if ($amount === null || $amount === 0.0) {
            return null;
        }

        $rounded = $precision !== null ? \round($amount, $precision) : $amount;

        return new self($rounded, $taxType, $currency);
    }

    public function isZero(): bool
    {
        return $this->amount === 0.0;
    }

    public function isLessThan(self $other): bool
    {
        return $this->amount < $other->amount;
    }

    public static function isVatRoundTripSafe(float $grossAmount, TaxRate $taxRate): bool
    {
        $rate = $taxRate->toDecimal();
        $gross = \round($grossAmount, self::DEFAULT_PRECISION);
        $net = \round($gross / (1 + $rate), self::DEFAULT_PRECISION);
        $reconstructed = \round($net * (1 + $rate), self::DEFAULT_PRECISION);

        return $gross === $reconstructed;
    }

    public static function fromTaxType(float $amount, TaxType $taxType, string $currency = 'GBP', ?int $precision = self::DEFAULT_PRECISION): self
    {
        return match ($taxType) {
            TaxType::Exclusive => self::exclusive($amount, $currency, $precision),
            TaxType::Inclusive => self::inclusive($amount, $currency, $precision),
            TaxType::ZeroRated => self::zeroRated($amount, $currency, $precision),
        };
    }
}
