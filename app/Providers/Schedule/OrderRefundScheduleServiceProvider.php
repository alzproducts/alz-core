<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Infrastructure\Jobs\OrderRefund\ReconcileRefundsJob;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class OrderRefundScheduleServiceProvider extends ServiceProvider
{
    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        Schedule::job(ReconcileRefundsJob::class)
            ->name('order-refunds-reconcile')
            ->everyMinute()
            ->onOneServer();
    }
}
