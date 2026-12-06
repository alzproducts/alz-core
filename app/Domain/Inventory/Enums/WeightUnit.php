<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

enum WeightUnit: string
{
    case Kilogram = 'Kilogram';
    case Gram = 'Gram';

    public function toGrams(float $value): float
    {
        return match ($this) {
            self::Kilogram => $value * 1000,
            self::Gram => $value,
        };
    }

    public function toKilograms(float $value): float
    {
        return match ($this) {
            self::Kilogram => $value,
            self::Gram => $value / 1000,
        };
    }
}
