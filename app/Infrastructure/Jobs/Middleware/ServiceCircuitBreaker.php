<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\Vendor;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Log;

/**
 * Holds a vendor's queued jobs once the vendor has failed too often. List it inside HandleApiExceptions, which
 * otherwise releases a failure that names a wait before it is counted.
 */
final readonly class ServiceCircuitBreaker
{
    private const int MAX_FAILURES = 10;

    private const int WINDOW_SECONDS = 300;

    private const int RELEASE_MARGIN_SECONDS = 3;

    public function __construct(private Vendor $vendor) {}

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function handle(AbstractJob $job, Closure $next): void
    {
        $limiter = \app(RateLimiter::class);

        if ($limiter->tooManyAttempts($this->holdKey(), 1)) {
            $job->release($limiter->availableIn($this->holdKey()) + self::RELEASE_MARGIN_SECONDS);

            return;
        }

        try {
            $next($job);
        } catch (ExternalServiceUnavailableException $e) {
            if ($this->vendor->caused($e)) {
                $this->countFailure($limiter, self::waitAsked($e));
            }

            throw $e;
        }
    }

    private static function waitAsked(ExternalServiceUnavailableException $failure): ?int
    {
        // intentional: a claimed action wraps the vendor's failure in one that names our own retry delay.
        while ($failure->getPrevious() instanceof ExternalServiceUnavailableException) {
            $failure = $failure->getPrevious();
        }

        return $failure->retryAfter;
    }

    private function countFailure(RateLimiter $limiter, ?int $wait): void
    {
        if ($limiter->increment($this->failuresKey(), self::WINDOW_SECONDS) < self::MAX_FAILURES) {
            return;
        }

        $windowLeft = $limiter->availableIn($this->failuresKey());
        $holdSeconds = \min($wait ?? $windowLeft, $windowLeft);

        // intentional: only the first hit sets the hold's end, so a job already running when it starts cannot move it.
        if ($holdSeconds > 0 && $limiter->increment($this->holdKey(), $holdSeconds) === 1) {
            Log::warning('Vendor failing, holding its queued jobs', [
                'vendor' => $this->vendor->value,
                'hold_seconds' => $holdSeconds,
            ]);
        }
    }

    private function failuresKey(): string
    {
        return 'service_circuit_breaker:' . $this->vendor->value;
    }

    private function holdKey(): string
    {
        return $this->failuresKey() . ':hold';
    }
}
