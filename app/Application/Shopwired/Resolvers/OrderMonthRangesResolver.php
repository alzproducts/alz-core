<?php

declare(strict_types=1);

namespace App\Application\Shopwired\Resolvers;

use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;

final readonly class OrderMonthRangesResolver
{
    private const int MONTHS_PER_YEAR = 12;

    /**
     * @return list<DateRange> newest first; the current month ends at $now
     */
    public function since(DateTimeImmutable $oldest, DateTimeImmutable $now): array
    {
        $first = $oldest->setTimezone($now->getTimezone());
        $monthsAgo = ((int) $now->format('Y') - (int) $first->format('Y')) * self::MONTHS_PER_YEAR
            + (int) $now->format('n') - (int) $first->format('n');

        return $this->latest($monthsAgo + 1, 0, $now);
    }

    /**
     * @param int $offset months to skip, counting back from the current one
     *
     * @return list<DateRange> newest first; the current month ends at $now
     */
    public function latest(int $months, int $offset, DateTimeImmutable $now): array
    {
        $ranges = [];

        for ($monthsAgo = $offset; $monthsAgo < $offset + $months; $monthsAgo++) {
            $ranges[] = new DateRange(
                self::monthStart($now, $monthsAgo),
                $monthsAgo === 0 ? $now : self::monthStart($now, $monthsAgo - 1),
            );
        }

        return $ranges;
    }

    private static function monthStart(DateTimeImmutable $now, int $monthsAgo): DateTimeImmutable
    {
        return $now->setDate((int) $now->format('Y'), (int) $now->format('n') - $monthsAgo, 1)->setTime(0, 0);
    }
}
