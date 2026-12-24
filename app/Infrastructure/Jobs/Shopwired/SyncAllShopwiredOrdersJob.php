<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Shopwired\Enums\OrderBackfillTrigger;
use App\Application\Shopwired\Resolvers\OrderMonthRangesResolver;
use App\Application\Shopwired\UseCases\BackfillShopwiredOrdersUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncAllShopwiredOrdersJob extends AbstractJob implements ShouldBeUnique
{
    public int $tries = 6;

    public int $maxExceptions = 3;

    /**
     * @var array<int>
     */
    public array $backoff = [60, 300, 3600];

    public int $timeout = 300;

    public int $uniqueFor = 18000;

    public function __construct()
    {
        $this->onQueue(QueueName::Background->value);
    }

    public function uniqueId(): string
    {
        return 'sync-all-shopwired-orders';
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

    public function handle(
        OrderClientInterface $orderClient,
        OrderMonthRangesResolver $monthRanges,
        BackfillShopwiredOrdersUseCase $backfill,
    ): void {
        $oldest = $orderClient->findOldestOrderDate();

        if ($oldest !== null) {
            $backfill->execute(
                $monthRanges->since($oldest, \now()->toDateTimeImmutable()),
                OrderBackfillTrigger::MonthlySchedule,
            );
        }
    }
}
