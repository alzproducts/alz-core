<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\UseCases\SyncCustomersUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncShopwiredCustomersJob extends AbstractJob implements ShouldBeUnique
{
    public int $tries = 6;

    public int $maxExceptions = 3;
    public int $uniqueFor = 10000;

    public function uniqueId(): string
    {
        return 'sync-shopwired-customers';
    }

    /**
     * @param int|null $maxTradePages
     * @param int|null $maxNonTradePages
     */
    public function __construct(
        private readonly ?int $maxTradePages = null,
        private readonly ?int $maxNonTradePages = null,
    ) {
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

    /**
     * @var array<int>
     */
    public array $backoff = [60, 300, 3600];

    public int $timeout = 9000;

    public function handle(SyncCustomersUseCase $useCase): void
    {
        $useCase->execute($this->maxTradePages, $this->maxNonTradePages);
    }

}
