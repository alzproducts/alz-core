<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The days a history plays on, numbered from 0. They span the start of a month and of British Summer Time, and syncs are
 * given them as midnights in London, as the scheduler gives them.
 */
final class SpendCalendar
{
    /** Clocks go forward on the fourth of these days. */
    private const array DATES = [
        '2026-03-26',
        '2026-03-27',
        '2026-03-28',
        '2026-03-29',
        '2026-03-30',
        '2026-03-31',
        '2026-04-01',
        '2026-04-02',
    ];

    public const int LAST_DAY = 7;

    public static function date(int $day): string
    {
        return self::DATES[$day] ?? self::DATES[self::LAST_DAY];
    }

    public static function range(int $firstDay, int $lastDay): DateRange
    {
        $london = new DateTimeZone('Europe/London');

        return new DateRange(new DateTimeImmutable(self::date($firstDay), $london), new DateTimeImmutable(self::date($lastDay), $london));
    }
}
