<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\Exceptions\Infrastructure\AbstractInfrastructureException;
use App\Infrastructure\Jobs\AbstractJob;
use Closure;

final class HandleDatabaseExceptions
{
    public function handle(AbstractJob $job, Closure $next): void
    {
        try {
            $next($job);
        } catch (AbstractInfrastructureException|PermanentApiFailure $e) {
            $job->fail($e);
        }
    }
}
