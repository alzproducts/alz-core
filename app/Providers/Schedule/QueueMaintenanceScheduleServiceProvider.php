<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;

final class QueueMaintenanceScheduleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Schedule::command('horizon:snapshot')
            ->everyFiveMinutes()
            ->onOneServer();

        Schedule::command('queue:prune-failed --hours=168')
            ->daily()
            ->onOneServer();
    }
}
