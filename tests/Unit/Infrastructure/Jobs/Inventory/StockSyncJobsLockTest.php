<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Inventory;

use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Inventory\UseCases\SyncDeltaStockToShopwiredUseCase;
use App\Application\Inventory\UseCases\SyncFullStockToShopwiredUseCase;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Infrastructure\Jobs\Inventory\SyncDeltaStockToShopwiredJob;
use App\Infrastructure\Jobs\Inventory\SyncFullStockToShopwiredJob;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(SyncDeltaStockToShopwiredJob::class)]
#[CoversClass(SyncFullStockToShopwiredJob::class)]
final class StockSyncJobsLockTest extends TestCase
{
    /** @var list<int> */
    private array $lockWaits = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $lockManager = Mockery::mock(LockManagerInterface::class);
        $lockManager->shouldReceive('withLock')
            ->andReturnUsing(function (string $name, int $timeoutSeconds): never {
                $this->lockWaits[] = $timeoutSeconds;

                throw new LockAcquisitionException($name, $timeoutSeconds);
            });

        $this->app->instance(LockManagerInterface::class, $lockManager);
        $this->app->instance(StockDashboardsClientInterface::class, Mockery::mock(StockDashboardsClientInterface::class));
        $this->app->instance(StockClientInterface::class, Mockery::mock(StockClientInterface::class));
    }

    #[Test]
    public function stock_sync_lock_waits_fit_inside_their_job_timeouts(): void
    {
        $delta = new SyncDeltaStockToShopwiredJob()->withFakeQueueInteractions();
        $full = new SyncFullStockToShopwiredJob()->withFakeQueueInteractions();

        $delta->handle(\app(SyncDeltaStockToShopwiredUseCase::class));
        $full->handle(\app(SyncFullStockToShopwiredUseCase::class));

        self::assertCount(2, $this->lockWaits);
        self::assertLessThanOrEqual(\intdiv($delta->timeout, 2), $this->lockWaits[0]);
        self::assertLessThanOrEqual(\intdiv($full->timeout, 2), $this->lockWaits[1]);
    }

    #[Test]
    public function a_stock_sync_that_cannot_get_the_lock_is_released_for_retry(): void
    {
        $delta = new SyncDeltaStockToShopwiredJob()->withFakeQueueInteractions();
        $full = new SyncFullStockToShopwiredJob()->withFakeQueueInteractions();

        $delta->handle(\app(SyncDeltaStockToShopwiredUseCase::class));
        $full->handle(\app(SyncFullStockToShopwiredUseCase::class));

        $delta->assertReleased(30);
        $full->assertReleased(60);
    }
}
