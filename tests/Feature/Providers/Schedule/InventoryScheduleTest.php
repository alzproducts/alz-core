<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Providers\Schedule\InventoryScheduleServiceProvider;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see InventoryScheduleServiceProvider */
#[CoversNothing]
final class InventoryScheduleTest extends TestCase
{
    #[Test]
    public function the_stuck_sku_change_check_runs_every_five_minutes_on_one_server(): void
    {
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $e): bool => $e->description === 'alert-stuck-sku-changes',
        );

        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
        $this->assertTrue($event->withoutOverlapping);
    }
}
