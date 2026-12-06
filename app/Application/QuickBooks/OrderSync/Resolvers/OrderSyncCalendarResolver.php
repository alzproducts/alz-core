<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\Resolvers;

use DateTimeImmutable;
use DateTimeZone;

final class OrderSyncCalendarResolver
{
    private const string BUSINESS_TIMEZONE = 'Europe/London';

    public static function documentDate(DateTimeImmutable $placedAt): DateTimeImmutable
    {
        return $placedAt->setTimezone(new DateTimeZone(self::BUSINESS_TIMEZONE));
    }

    public static function startOfDate(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date
            ->setTimezone(new DateTimeZone(self::BUSINESS_TIMEZONE))
            ->setDate((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'))
            ->setTime(0, 0);
    }

    /**
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    public static function rangeBounds(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return [self::startOfDate($from), self::startOfDate($to->modify('+1 day'))];
    }
}
