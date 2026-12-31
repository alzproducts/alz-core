<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs;

use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\MemoryTrackingMiddleware;
use App\Infrastructure\Jobs\Middleware\NoteJobDeadline;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use DateTimeImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * A job names the vendors it calls and one retry profile; its tries, delays, window and middleware order follow from them.
 */
abstract class AbstractJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Seconds. Laravel's own default, which JobQueueSettingsRule makes every job replace with its own. */
    public int $timeout = 60;

    public bool $failOnTimeout = true;

    // intentional: real properties, never hooks, as unserialize() returns false for a queued payload that holds a hooked one.
    public int $tries = 0;

    // intentional: Laravel reads this limit only from a property, so a maxExceptions() method would be ignored.
    public ?int $maxExceptions = null;

    /** @var list<int> */
    public array $backoff = [];

    public function __construct()
    {
        $profile = $this->retryProfile();

        $this->tries = $profile->tries();
        $this->maxExceptions = $profile->maxFailures();
        $this->backoff = $profile->delays();
    }

    abstract public function retryProfile(): RetryProfile;

    /**
     * @return list<Vendor> the vendors whose failures hold this job
     */
    abstract public function vendors(): array;

    public function retryUntil(): ?DateTimeImmutable
    {
        $seconds = $this->retryWindowSeconds();

        return $seconds === null ? null : \now()->addSeconds($seconds)->toDateTimeImmutable();
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            new NoteJobDeadline(),
            new MemoryTrackingMiddleware(),
            ...$this->outerMiddleware(),
            ...($this->releasesOnWait() ? [new HandleApiExceptions()] : []),
            // intentional: inside HandleApiExceptions, which releases a failure that names a wait before anything outside sees it.
            ...\array_map(static fn(Vendor $vendor): ServiceCircuitBreaker => new ServiceCircuitBreaker($vendor), $this->vendors()),
            ...$this->innerMiddleware(),
        ];
    }

    private function releasesOnWait(): bool
    {
        // intentional: a release is never counted, so one try loses the real failure and a slow query repeats until the window ends.
        return $this->retryProfile() !== RetryProfile::Once && $this->vendors() !== [];
    }

    /**
     * Overridden only with an `intentional:` reason.
     */
    protected function retryWindowSeconds(): ?int
    {
        return $this->retryProfile()->windowSeconds();
    }

    /**
     * @return list<object> the job's own locks and skips, and FailOnPermanentFailures
     */
    protected function outerMiddleware(): array
    {
        return [];
    }

    /**
     * @return list<object> what a held job must not reach: a start limiter, or ReleaseOnLockTimeout
     */
    protected function innerMiddleware(): array
    {
        return [];
    }
}
