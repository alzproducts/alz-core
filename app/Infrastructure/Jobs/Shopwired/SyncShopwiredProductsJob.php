<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\UseCases\SyncProductsUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncShopwiredProductsJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 900;

    public int $uniqueFor = 1200;

    public function uniqueId(): string
    {
        return 'sync-shopwired-products';
    }

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Low->value);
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

    public function handle(SyncProductsUseCase $useCase): void
    {
        $useCase->execute();
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredApi(),
        ];
    }
}
