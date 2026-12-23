<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Linnworks\Enums\OrderSyncTier;
use App\Application\Linnworks\UseCases\SyncLinnworksOrdersUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncLinnworksOrdersJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 3600;

    public int $uniqueFor = 4200;

    public function __construct(
        public readonly OrderSyncTier $tier,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Low->value);
    }

    public function uniqueId(): string
    {
        return 'sync-linnworks-orders-' . $this->tier->value;
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Import;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Linnworks];
    }

    public function handle(SyncLinnworksOrdersUseCase $useCase): void
    {
        $useCase->execute($this->tier->fromDate(\now()->toDateTimeImmutable()));
    }
}
