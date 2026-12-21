<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Linnworks;

use App\Application\Contracts\Linnworks\PurchaseDashboardsClientInterface;
use App\Application\Linnworks\UseCases\SyncPurchaseOrderCoreUseCase;
use App\Infrastructure\Jobs\Linnworks\SyncFastPurchaseOrdersJob;
use DateTimeImmutable;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(SyncFastPurchaseOrdersJob::class)]
#[Group('bypass-finals')]
final class SyncFastPurchaseOrdersJobTest extends TestCase
{
    #[Test]
    public function it_asks_for_orders_created_since_the_first_of_the_month_six_months_back(): void
    {
        $this->travelTo(new DateTimeImmutable('2026-01-15 10:30:00'));
        $dashboardsClient = Mockery::mock(PurchaseDashboardsClientInterface::class);
        $dashboardsClient->expects('getFastSyncPurchaseOrderIds')
            ->withArgs(static fn(DateTimeImmutable $createdSince, bool $includeDeliveredToday): bool => $createdSince->format('Y-m-d H:i:s') === '2025-07-01 00:00:00' && $includeDeliveredToday)
            ->andReturn([]);
        $useCase = Mockery::mock(SyncPurchaseOrderCoreUseCase::class);
        $useCase->shouldNotReceive('execute');

        new SyncFastPurchaseOrdersJob()->handle($useCase, $dashboardsClient);
    }
}
