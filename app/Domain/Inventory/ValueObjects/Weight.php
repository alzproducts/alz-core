<?php

declare(strict_types=1);

namespace App\Domain\Inventory\ValueObjects;

use App\Domain\Inventory\Enums\WeightUnit;
use Webmozart\Assert\Assert;

final readonly class Weight
{
    public function __construct(
        public float $value,
        public WeightUnit $unit,
    ) {
        Assert::greaterThanEq($value, 0, 'Weight cannot be negative');
    }

    public static function zero(WeightUnit $unit = WeightUnit::Kilogram): self
    {
        return new self(0.0, $unit);
    }

    public static function kilogram(float $value): self
    {
        return new self($value, WeightUnit::Kilogram);
    }

    public static function gram(float $value): self
    {
        return new self($value, WeightUnit::Gram);
    }

    public function isEmpty(): bool
    {
        return $this->value === 0.0;
    }

    public function inGrams(): float
    {
        return $this->unit->toGrams($this->value);
    }

    public function inKilograms(): float
    {
        return $this->unit->toKilograms($this->value);
    }

    public function convertTo(WeightUnit $targetUnit): self
    {
        if ($this->unit === $targetUnit) {
            return $this;
        }

        $valueInGrams = $this->inGrams();
        $convertedValue = $targetUnit === WeightUnit::Gram
            ? $valueInGrams
            : $valueInGrams / 1000;

        return new self($convertedValue, $targetUnit);
    }
}
