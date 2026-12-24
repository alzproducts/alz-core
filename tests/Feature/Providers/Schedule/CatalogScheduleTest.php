<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Providers\Schedule\CatalogScheduleServiceProvider;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see CatalogScheduleServiceProvider */
#[CoversNothing]
final class CatalogScheduleTest extends TestCase
{
    private const string FIRST_SUNDAY = '2026-01-04 00:00:00';

    #[Test]
    public function the_shipping_options_filter_sync_never_starts_in_the_same_minute_as_the_full_stock_sync(): void
    {
        $filterSync = new CronExpression($this->event('sync-shipping-options-filters')->expression);
        $fullStockSync = new CronExpression($this->event('sync-full-stock-to-shopwired')->expression);
        $hour = CarbonImmutable::parse(self::FIRST_SUNDAY, 'Europe/London');

        $sharedMinutes = \array_filter(
            \range(0, 59),
            static fn(int $minute): bool => $filterSync->isDue($hour->addMinutes($minute))
                && $fullStockSync->isDue($hour->addMinutes($minute)),
        );

        $this->assertSame([], $sharedMinutes);
    }

    #[Test]
    public function the_availability_filter_sync_runs_every_ten_minutes_apart_from_the_other_filter_syncs(): void
    {
        $dueMinutes = self::dueMinutes($this->event('sync-availability-filters'));

        $this->assertSame([7, 17, 27, 37, 47, 57], $dueMinutes);

        foreach (['sync-rating-filters', 'sync-vat-relief-filters', 'sync-offers-filters', 'sync-shipping-offers-filters', 'sync-shipping-options-filters'] as $other) {
            $this->assertSame([], \array_intersect($dueMinutes, self::dueMinutes($this->event($other))), $other);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function popularitySnapshots(): iterable
    {
        yield 'product' => ['sync-product-popularity-ranking-snapshot'];
        yield 'sku' => ['sync-sku-popularity-ranking-snapshot'];
        yield 'credit product' => ['sync-credit-product-popularity-ranking-snapshot'];
    }

    #[Test]
    #[DataProvider('popularitySnapshots')]
    public function the_sort_order_sync_starts_after_the_weekly_popularity_snapshot_can_have_finished(string $snapshot): void
    {
        $sunday = CarbonImmutable::parse(self::FIRST_SUNDAY, 'Europe/London');
        $snapshotEvent = $this->event($snapshot);

        $snapshotDeadline = CarbonImmutable::instance($snapshotEvent->nextRunDate($sunday))->addMinutes($snapshotEvent->expiresAt);
        $sortOrderStart = CarbonImmutable::instance($this->event('sync-product-sort-orders')->nextRunDate($sunday));

        $this->assertTrue($sortOrderStart->greaterThanOrEqualTo($snapshotDeadline));
        $this->assertTrue($sortOrderStart->isSameDay($snapshotDeadline));
    }

    /** @return list<int> */
    private static function dueMinutes(Event $event): array
    {
        $cron = new CronExpression($event->expression);
        $hour = CarbonImmutable::parse(self::FIRST_SUNDAY, 'Europe/London');

        return \array_values(\array_filter(
            \range(0, 59),
            static fn(int $minute): bool => $cron->isDue($hour->addMinutes($minute)),
        ));
    }

    private function event(string $name): Event
    {
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $e): bool => $e->description === $name,
        );
        $this->assertInstanceOf(Event::class, $event);

        return $event;
    }
}
