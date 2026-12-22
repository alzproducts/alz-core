<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Infrastructure\Jobs\AbstractJob;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Log;

/**
 * Releases a job whose lock another job still holds, so the wait never counts towards its $maxExceptions.
 * A lock-store failure is rethrown.
 */
final readonly class ReleaseOnLockTimeout
{
    public function __construct(private int $delaySeconds) {}

    /**
     * @throws LockAcquisitionException
     */
    public function handle(AbstractJob $job, Closure $next): void
    {
        try {
            $next($job);
        } catch (LockAcquisitionException $e) {
            if (!$e->getPrevious() instanceof LockTimeoutException) {
                throw $e;
            }

            Log::info('Job lock still held, releasing for retry', ['job' => $job::class, ...$e->context()]);
            $job->release($this->delaySeconds);
        }
    }
}
