<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs;

use App\Domain\ContactSubmission\ValueObjects\ActionAttempts;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

/**
 * One delivery attempt of a claimed action: the queue retries for as long as the action itself may be tried.
 */
abstract class AbstractClaimedActionJob extends AbstractJob implements ShouldBeUnique
{
    private const int RETRY_WINDOW_HOURS = 14;

    public int $tries = ActionAttempts::LIMIT;

    public int $maxExceptions = ActionAttempts::LIMIT;

    public int $timeout = 75;

    /** @var array<int> */
    public array $backoff = ActionAttempts::RETRY_DELAYS;

    public int $uniqueFor = 300;

    abstract protected function circuitBreaker(): ServiceCircuitBreaker;

    /** @return list<object> */
    public function middleware(): array
    {
        // intentional: HandleApiExceptions wraps the breaker so the breaker still counts transients carrying retryAfter
        return [
            ...parent::middleware(),
            new HandleApiExceptions(),
            $this->circuitBreaker(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(self::RETRY_WINDOW_HOURS)->toDateTimeImmutable();
    }
}
