<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\UseCases\SyncProductsUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncShopwiredProductsJob extends AbstractJob implements ShouldBeUnique
{
    public int $tries = 10;

    public int $maxExceptions = 5;
    /**
     * @var array<int>
     */
    public array $backoff = [30, 60, 120, 240];

    public int $timeout = 900;

    public int $uniqueFor = 1200;

    public function uniqueId(): string
    {
        return 'sync-shopwired-products';
    }

    public function __construct()
    {
        $this->onQueue(QueueName::Low->value);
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

    public function handle(SyncProductsUseCase $useCase): void
    {
        $useCase->execute();
    }

}
