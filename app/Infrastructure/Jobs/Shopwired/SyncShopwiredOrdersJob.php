<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\UseCases\SyncOrdersUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncShopwiredOrdersJob extends AbstractJob implements ShouldBeUnique
{
    public int $uniqueFor = 18000;

    public function uniqueId(): string
    {
        return 'sync-shopwired-orders';
    }

    public function __construct(
        private readonly int $maxPages,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Background->value);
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

    public int $timeout = 14400;

    public function handle(SyncOrdersUseCase $useCase): void
    {
        $useCase->execute($this->maxPages);
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredApi(),
        ];
    }
}
