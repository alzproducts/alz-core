<?php

declare(strict_types=1);

namespace App\Providers\Schedule;

use App\Infrastructure\Jobs\ContactForm\CleanupStaleContactActionsJob;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class ContactFormScheduleServiceProvider extends ServiceProvider
{
    /**
     * @throws RuntimeException
     */
    public function boot(): void
    {
        Schedule::job(new CleanupStaleContactActionsJob())
            ->name('cleanup-stale-contact-actions')
            ->everyFiveMinutes()
            ->onOneServer()
            ->withoutOverlapping(5);
    }
}
