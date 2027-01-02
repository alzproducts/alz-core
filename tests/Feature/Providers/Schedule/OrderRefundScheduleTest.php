<?php

declare(strict_types=1);

namespace Tests\Feature\Providers\Schedule;

use App\Infrastructure\Jobs\OrderRefund\ReconcileRefundsJob;
use App\Providers\Schedule\OrderRefundScheduleServiceProvider;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see OrderRefundScheduleServiceProvider */
#[CoversNothing]
final class OrderRefundScheduleTest extends TestCase
{
    #[Test]
    public function the_sweep_is_queued_every_minute_on_one_server(): void
    {
        \config(['cache.default' => 'array']);
        Queue::fake();
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $event): bool => $event->description === 'order-refunds-reconcile',
        );
        $this->assertInstanceOf(Event::class, $event);

        $event->run($this->app);

        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
        $this->assertCount(1, Queue::pushed(ReconcileRefundsJob::class));
    }
}
