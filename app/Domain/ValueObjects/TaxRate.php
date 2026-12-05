<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class TaxRate
{
    private const float UK_STANDARD_RATE = 20.0;

    private function __construct(
        public float $percentage,
    ) {
        Assert::greaterThanEq($percentage, 0, 'Tax rate cannot be negative');
    }

    public static function fromPercentage(float $percentage): self
    {
        return new self($percentage);
    }

    public static function fromDecimal(float $decimal): self
    {
        return new self($decimal * 100);
    }

    public static function standard(): self
    {
        return new self(self::UK_STANDARD_RATE);
    }

    public static function zero(): self
    {
        return new self(0.0);
    }

    public function toDecimal(): float
    {
        return $this->percentage / 100;
    }

    public function isZero(): bool
    {
        return $this->percentage === 0.0;
    }

    public function isStandard(): bool
    {
        return $this->percentage === self::UK_STANDARD_RATE;
    }
}
