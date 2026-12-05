<?php

declare(strict_types=1);

namespace Database\Seeders\OrderSlice;

use Database\Seeders\ProductSlice\Builders\SeedRandom;

final class OrderMonth
{
    private const string FIRST_PLACED_AT = '2026-10-01 12:00:00';

    private const string LAST_PLACED_AT = '2026-10-31 12:00:00';

    public static function first(): int
    {
        return SeedRandom::parseTimestamp(self::FIRST_PLACED_AT);
    }

    public static function last(): int
    {
        return SeedRandom::parseTimestamp(self::LAST_PLACED_AT);
    }
}
