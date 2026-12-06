<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Infrastructure\Jobs\Shopwired\SyncShopwiredCustomFieldsJob;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredFilterGroupsJob;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;

final class ShopwiredDefinitionScheduleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerCustomFieldSchedule();
        $this->registerFilterGroupSchedule();
    }

    private function registerCustomFieldSchedule(): void
    {
        Schedule::job(new SyncShopwiredCustomFieldsJob())
            ->name('sync-shopwired-custom-fields')
            ->hourly()
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(5);
    }

    private function registerFilterGroupSchedule(): void
    {
        Schedule::job(new SyncShopwiredFilterGroupsJob())
            ->name('sync-shopwired-filter-groups')
            ->hourly()
            ->timezone('Europe/London')
            ->onOneServer()
            ->withoutOverlapping(5);
    }
}
