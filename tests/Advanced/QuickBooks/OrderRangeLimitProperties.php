<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooks;

use App\Application\QuickBooks\OrderSync\Resolvers\OrderRangeLimitResolver;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;
use Eris\Generator;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

/**
 * Dates are whole days since 1970-01-01, so a limit is plain arithmetic.
 */
#[CoversNothing]
final class OrderRangeLimitProperties extends AbstractPropertyTestCase
{
    private const int MOST_DAYS = 31;

    #[Test]
    public function a_range_is_accepted_only_when_it_breaks_no_limit(): void
    {
        $this->property(
            static function (int $day, int $minute, int $toAfterToday, int $days, int $floorAfterFrom): void {
                $now = self::timestamp($day, $minute);
                $to = LondonClock::dayAt($now) + $toAfterToday;
                $from = $to - $days + 1;

                self::assertSame(
                    self::brokenLimitFields($toAfterToday, $days, $floorAfterFrom) === [],
                    self::refusedFields($from, $to, $now, $from + $floorAfterFrom) === [],
                );
            },
            ...self::ranges(),
        );
    }

    #[Test]
    public function a_refusal_names_the_field_of_a_limit_the_range_breaks(): void
    {
        $this->property(
            static function (int $day, int $minute, int $toAfterToday, int $days, int $floorAfterFrom): void {
                $now = self::timestamp($day, $minute);
                $to = LondonClock::dayAt($now) + $toAfterToday;
                $from = $to - $days + 1;

                self::assertSame([], \array_diff(
                    self::refusedFields($from, $to, $now, $from + $floorAfterFrom),
                    self::brokenLimitFields($toAfterToday, $days, $floorAfterFrom),
                ));
            },
            ...self::ranges(),
        );
    }

    #[Test]
    public function every_range_is_refused_under_from_while_the_floor_is_unset(): void
    {
        $this->property(
            static function (int $day, int $minute, int $toAfterToday, int $days): void {
                $now = self::timestamp($day, $minute);
                $to = LondonClock::dayAt($now) + $toAfterToday;

                self::assertSame(['from'], self::refusedFields($to - $days + 1, $to, $now, null));
            },
            ...\array_slice(self::ranges(), 0, 4),
        );
    }

    /**
     * @return list<string>
     */
    private static function brokenLimitFields(int $toAfterToday, int $days, int $floorAfterFrom): array
    {
        return [
            ...($toAfterToday > 0 || $days > self::MOST_DAYS ? ['to'] : []),
            ...($floorAfterFrom > 0 ? ['from'] : []),
        ];
    }

    /**
     * @return list<array-key>
     */
    private static function refusedFields(int $from, int $to, int $now, ?int $floor): array
    {
        try {
            OrderRangeLimitResolver::assertWithinLimits(
                new DateRange(self::date($from), self::date($to)),
                new DateTimeImmutable("@{$now}"),
                $floor === null ? null : self::date($floor),
            );
        } catch (ValidationFailedException $refusal) {
            return \array_keys($refusal->context);
        }

        return [];
    }

    private static function date(int $day): DateTimeImmutable
    {
        return new DateTimeImmutable(LondonClock::dateOf($day));
    }

    private static function timestamp(int $day, int $minute): int
    {
        return $day * 86_400 + $minute * 60;
    }

    /**
     * The day and minute of now, how far the to date is after today, the days in the range, and how far the floor is after the from date.
     *
     * @return list<Generator<mixed>>
     */
    private static function ranges(): array
    {
        return [
            WholeNumber::between(18_000, 25_000),
            Generators::oneOf(WholeNumber::between(0, 1439), WholeNumber::between(1370, 1439)),
            Generators::oneOf(WholeNumber::between(-2, 2), WholeNumber::between(-400, 40)),
            Generators::oneOf(WholeNumber::between(1, 31), WholeNumber::between(29, 33), WholeNumber::between(1, 400)),
            Generators::oneOf(WholeNumber::between(-2, 2), WholeNumber::between(-400, 40)),
        ];
    }
}
