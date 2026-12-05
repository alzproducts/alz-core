<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\UseCases\SyncOrdersUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncShopwiredOrdersJob extends AbstractJob implements ShouldBeUnique
{
    public int $tries = 6;

    public int $maxExceptions = 3;
    public int $uniqueFor = 18000;

    public function uniqueId(): string
    {
        return 'sync-shopwired-orders';
    }

    /**
     * @param int|null $maxPages
     */
    public function __construct(
        private readonly ?int $maxPages = null,
    ) {
        $this->onQueue(QueueName::Background->value);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            ServiceRateLimiter::shopwiredApi(),
            ServiceCircuitBreaker::shopwired(),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(24)->toDateTimeImmutable();
    }

    /**
     * @var array<int>
     */
    public array $backoff = [60, 300, 3600];

    public int $timeout = 14400;

    public function handle(SyncOrdersUseCase $useCase): void
    {
        $useCase->execute($this->maxPages);
    }

}
