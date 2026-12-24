<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Linnworks\UseCases\BackfillLinnworksOrdersUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncHistoricalLinnworksOrdersJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 43200;

    public int $uniqueFor = 50400;

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Background->value);
    }

    public function uniqueId(): string
    {
        return 'sync-historical-linnworks-orders';
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Once;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Linnworks];
    }

    public function handle(
        BackfillLinnworksOrdersUseCase $useCase,
        OrderDashboardsClientInterface $dashboardsClient,
    ): void {
        $orderIds = $dashboardsClient->getProcessedOrderIdsByOrderDate();

        if ($orderIds !== []) {
            $useCase->execute($orderIds);
        }
    }
}
