<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

enum Casing: int
{
    case AsTyped = 0;

    case Upper = 1;

    case Lower = 2;

    public function of(string $name): string
    {
        return match ($this) {
            self::AsTyped => $name,
            self::Upper => \mb_strtoupper($name),
            self::Lower => \mb_strtolower($name),
        };
    }
}
