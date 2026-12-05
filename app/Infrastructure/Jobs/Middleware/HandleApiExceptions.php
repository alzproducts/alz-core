<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Infrastructure\Jobs\AbstractJob;
use Closure;
use Illuminate\Support\Facades\Log;

final class HandleApiExceptions
{
    public function handle(AbstractJob $job, Closure $next): void
    {
        try {
            $next($job);
        } catch (TransientApiFailure $e) {
            self::releaseOrRethrow($job, $e);
        } catch (PermanentApiFailure $e) {
            $job->fail($e);
        }
    }

    /**
     * @throws TransientApiFailure
     */
    private static function releaseOrRethrow(AbstractJob $job, TransientApiFailure $e): void
    {
        Log::warning('Job transient failure, releasing for retry', [
            'job' => $job::class,
            'service' => $e->serviceName,
            'retry_after' => $e->retryAfter,
        ]);

        if ($e->retryAfter !== null) {
            $job->release($e->retryAfter);

            return;
        }

        throw $e;
    }
}
