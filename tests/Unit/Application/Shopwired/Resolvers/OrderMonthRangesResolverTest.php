<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\Resolvers;

use App\Application\Shopwired\Resolvers\OrderMonthRangesResolver;
use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrderMonthRangesResolver::class)]
final class OrderMonthRangesResolverTest extends TestCase
{
    #[Test]
    public function counts_back_from_the_31st_across_a_year_end_without_skipping_a_month(): void
    {
        $ranges = new OrderMonthRangesResolver()->latest(4, 0, self::london('2026-01-31 15:30:00'));

        self::assertSame([
            ['2026-01-01T00:00:00+00:00', '2026-01-31T15:30:00+00:00'],
            ['2025-12-01T00:00:00+00:00', '2026-01-01T00:00:00+00:00'],
            ['2025-11-01T00:00:00+00:00', '2025-12-01T00:00:00+00:00'],
            ['2025-10-01T00:00:00+01:00', '2025-11-01T00:00:00+00:00'],
        ], self::boundaries($ranges));
    }

    #[Test]
    public function an_offset_starts_from_a_complete_month(): void
    {
        $ranges = new OrderMonthRangesResolver()->latest(2, 1, self::london('2026-01-31 15:30:00'));

        self::assertSame([
            ['2025-12-01T00:00:00+00:00', '2026-01-01T00:00:00+00:00'],
            ['2025-11-01T00:00:00+00:00', '2025-12-01T00:00:00+00:00'],
        ], self::boundaries($ranges));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function oldestOrders(): iterable
    {
        yield 'earlier this month' => ['2026-01-02 09:00:00 Europe/London', '2026-01-31 15:30:00', ['2026-01']];
        yield 'last day of an earlier year' => ['2024-12-31 23:59:59 Europe/London', '2026-01-01 00:00:00', [
            '2026-01', '2025-12', '2025-11', '2025-10', '2025-09', '2025-08', '2025-07',
            '2025-06', '2025-05', '2025-04', '2025-03', '2025-02', '2025-01', '2024-12',
        ]];
        yield 'March in UTC but already April in London' => ['2026-03-31 23:30:00 UTC', '2026-04-15 12:00:00', ['2026-04']];
    }

    /**
     * @param list<string> $months
     */
    #[Test]
    #[DataProvider('oldestOrders')]
    public function covers_every_month_back_to_the_oldest_order_in_the_callers_time_zone(string $oldest, string $now, array $months): void
    {
        $ranges = new OrderMonthRangesResolver()->since(new DateTimeImmutable($oldest), self::london($now));

        self::assertSame($months, \array_map(static fn(DateRange $range): string => $range->from->format('Y-m'), $ranges));
    }

    private static function london(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('Europe/London'));
    }

    /**
     * @param list<DateRange> $ranges
     *
     * @return list<array{string, string}>
     */
    private static function boundaries(array $ranges): array
    {
        return \array_map(
            static fn(DateRange $range): array => [
                $range->from->format(DateTimeInterface::ATOM),
                $range->to->format(DateTimeInterface::ATOM),
            ],
            $ranges,
        );
    }
}
