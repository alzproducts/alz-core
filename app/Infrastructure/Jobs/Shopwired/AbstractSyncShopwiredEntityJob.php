<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Queue\Middleware\WithoutOverlapping;

abstract class AbstractSyncShopwiredEntityJob extends AbstractJob implements ShouldBeUniqueUntilProcessing
{
    private const int OVERLAP_RELEASE_SECONDS = 5;

    // intentional: outlives $timeout, so a crashed worker's lock frees itself without cutting a live job short.
    private const int OVERLAP_LOCK_EXPIRE_SECONDS = 120;

    public int $tries = 6;

    public int $maxExceptions = 3;

    public int $uniqueFor = 300;

    /** @var array<int> */
    public array $backoff = [30, 60, 120];

    public int $timeout = 90;

    public function __construct(
        protected readonly IntId $entityId,
    ) {
        $this->onQueue(QueueName::Default->value);
    }

    public function uniqueId(): string
    {
        return $this->uniqueIdPrefix() . $this->entityId->value;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            // intentional: a sync queued during a run must wait, or the older snapshot could be saved last.
            new WithoutOverlapping($this->uniqueId())
                ->releaseAfter(self::OVERLAP_RELEASE_SECONDS)
                ->expireAfter(self::OVERLAP_LOCK_EXPIRE_SECONDS),
            ServiceRateLimiter::shopwiredApi(),
            ServiceCircuitBreaker::shopwired(),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(4)->toDateTimeImmutable();
    }

    abstract protected function uniqueIdPrefix(): string;

}
