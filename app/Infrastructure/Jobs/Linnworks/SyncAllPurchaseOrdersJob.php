<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Contracts\Linnworks\PurchaseDashboardsClientInterface;
use App\Application\Linnworks\UseCases\SyncPurchaseOrderFullUseCase;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncAllPurchaseOrdersJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 21600;

    public int $uniqueFor = 28800;

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Background->value);
    }

    public function uniqueId(): string
    {
        return 'sync-all-purchase-orders';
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

    public function handle(
        SyncPurchaseOrderFullUseCase $useCase,
        PurchaseDashboardsClientInterface $dashboardsClient,
    ): void {
        $ids = $dashboardsClient->getAllPurchaseOrderIds();

        if ($ids !== []) {
            $useCase->execute($ids);
        }
    }
}
