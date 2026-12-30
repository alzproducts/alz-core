<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use App\Domain\Shared\ValueObjects\Deadline;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Support\RunningJob;
use Carbon\CarbonImmutable;
use Closure;

/**
 * Lets code that waits, such as a request limiter, see when the running job's timeout will kill it.
 */
final class NoteJobDeadline
{
    public function handle(AbstractJob $job, Closure $next): void
    {
        \app(RunningJob::class)->runUntil(
            Deadline::after(CarbonImmutable::now(), $job->timeout),
            static fn(): mixed => $next($job),
        );
    }
}
