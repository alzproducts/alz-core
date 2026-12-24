<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooks;

use DateTimeImmutable;

final class LondonClock
{
    private const int DAY_SECONDS = 86_400;

    /**
     * The date in London at a moment, as days since 1970-01-01.
     *
     * London is an hour ahead of UTC from 01:00 UTC on the last Sunday of March to 01:00 UTC on the last Sunday of October.
     */
    public static function dayAt(int $timestamp): int
    {
        $year = \gmdate('Y', $timestamp);
        $isSummer = $timestamp >= new DateTimeImmutable("last sunday of march {$year} 01:00 UTC")->getTimestamp()
            && $timestamp < new DateTimeImmutable("last sunday of october {$year} 01:00 UTC")->getTimestamp();

        return \intdiv($timestamp + ($isSummer ? 3600 : 0), self::DAY_SECONDS);
    }

    public static function dateOf(int $day): string
    {
        return \gmdate('Y-m-d', $day * self::DAY_SECONDS);
    }
}
