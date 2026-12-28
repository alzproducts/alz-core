<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Shopwired\Enums\OrderBackfillTrigger;
use App\Application\Shopwired\Resolvers\OrderMonthRangesResolver;
use App\Application\Shopwired\UseCases\BackfillShopwiredOrdersUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncAllShopwiredOrdersJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 300;

    public int $uniqueFor = 18000;

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Background->value);
    }

    public function uniqueId(): string
    {
        return 'sync-all-shopwired-orders';
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Import;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Shopwired];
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

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredApi(),
        ];
    }
}
