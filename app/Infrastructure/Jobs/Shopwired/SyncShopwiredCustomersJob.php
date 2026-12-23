<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Shopwired;

use App\Application\Shopwired\UseCases\SyncCustomersUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncShopwiredCustomersJob extends AbstractJob implements ShouldBeUnique
{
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

    public int $timeout = 9000;

    public function handle(SyncCustomersUseCase $useCase): void
    {
        $useCase->execute($this->maxTradePages, $this->maxNonTradePages);
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredApi(),
        ];
    }
}
