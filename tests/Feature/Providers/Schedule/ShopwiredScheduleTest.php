<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Providers\Schedule\ShopwiredScheduleServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see ShopwiredScheduleServiceProvider */
#[CoversNothing]
final class ShopwiredScheduleTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function quickSyncMoments(): iterable
    {
        yield 'first Sunday as the full order sync starts' => ['sync-shopwired-orders-hourly', '2026-01-04 01:00', false];
        yield 'first Sunday during the full customer sync' => ['sync-shopwired-customers-quick', '2026-01-04 06:00', false];
        yield 'first Sunday after the window' => ['sync-shopwired-orders-hourly', '2026-01-04 08:00', true];
        yield 'second Sunday inside window hours' => ['sync-shopwired-orders-hourly', '2026-01-11 03:00', true];
        yield 'first-week weekday inside window hours' => ['sync-shopwired-orders-hourly', '2026-01-05 03:00', true];
    }

    #[Test]
    #[DataProvider('quickSyncMoments')]
    public function quick_syncs_stand_down_while_the_monthly_full_syncs_run(string $name, string $londonTime, bool $runs): void
    {
        $this->travelTo(CarbonImmutable::parse($londonTime, 'Europe/London'));

        $this->assertSame($runs, $this->event($name)->filtersPass($this->app));
    }

    #[Test]
    public function the_monthly_full_syncs_start_inside_the_quick_sync_stand_down_window(): void
    {
        $firstSunday = CarbonImmutable::parse('2026-01-04 00:00', 'Europe/London');

        foreach (['sync-shopwired-orders-full', 'sync-shopwired-customers-full'] as $name) {
            $start = CarbonImmutable::instance($this->event($name)->nextRunDate($firstSunday))->setTimezone('Europe/London');
            $this->travelTo($start);

            $this->assertFalse($this->event('sync-shopwired-orders-hourly')->filtersPass($this->app), $name);
            $this->assertTrue($this->event($name)->filtersPass($this->app), $name);
        }
    }

    #[Test]
    public function the_six_hourly_order_sync_is_not_scheduled(): void
    {
        $orderSyncs = \array_filter(
            \array_map(static fn(Event $e): ?string => $e->description, $this->app->make(Schedule::class)->events()),
            static fn(?string $name): bool => \str_starts_with((string) $name, 'sync-shopwired-orders-'),
        );

        $this->assertSame(['sync-shopwired-orders-full', 'sync-shopwired-orders-hourly'], \array_values($orderSyncs));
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
