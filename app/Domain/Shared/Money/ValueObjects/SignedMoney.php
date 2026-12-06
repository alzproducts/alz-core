<?php

declare(strict_types=1);

namespace App\Domain\Shared\Money\ValueObjects;

use BcMath\Number;
use RoundingMode;
use Webmozart\Assert\Assert;

/**
 * A net GBP figure that can go negative, such as profit, held as an exact decimal. Money is a non-negative price with
 * a tax type; this is for computed figures.
 */
final readonly class SignedMoney
{
    private function __construct(
        private Number $amount,
    ) {}

    public static function fromString(string $amount): self
    {
        self::assertDecimal($amount);

        return new self(new Number($amount));
    }

    public function format(int $decimals = 2): string
    {
        Assert::greaterThanEq($decimals, 0, 'Decimals must be non-negative');

        // intentional: bcadd pads to the scale and turns a rounded negative zero into an unsigned one.
        return \bcadd($this->amount->round($decimals, RoundingMode::HalfAwayFromZero)->value, '0', $decimals);
    }

    public function isNegative(): bool
    {
        return $this->amount->compare(0) < 0;
    }

    /**
     * @phpstan-assert numeric-string $value
     */
    private static function assertDecimal(string $value): void
    {
        // intentional: `new Number('')` is silently 0 and exponents are not bcmath input, so only plain decimals pass.
        Assert::regex($value, '/^-?\d+(\.\d+)?$/', 'Signed money must be a plain decimal string');
    }
}
