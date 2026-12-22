<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Inventory;

use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Infrastructure\Jobs\Inventory\SyncDeltaStockToShopwiredJob;
use App\Infrastructure\Jobs\Inventory\SyncFullStockToShopwiredJob;
use App\Infrastructure\Jobs\Middleware\ReleaseOnLockTimeout;
use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Pipeline\Pipeline;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(SyncDeltaStockToShopwiredJob::class)]
#[CoversClass(SyncFullStockToShopwiredJob::class)]
#[CoversClass(ReleaseOnLockTimeout::class)]
final class StockSyncJobsLockTest extends TestCase
{
    /** @var list<int> */
    private array $lockWaits = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(StockDashboardsClientInterface::class, Mockery::mock(StockDashboardsClientInterface::class));
        $this->app->instance(StockClientInterface::class, Mockery::mock(StockClientInterface::class));
    }

    /** @return iterable<string, array{class-string<SyncDeltaStockToShopwiredJob|SyncFullStockToShopwiredJob>, int}> */
    public static function stockSyncJobs(): iterable
    {
        yield 'delta' => [SyncDeltaStockToShopwiredJob::class, 30];
        yield 'full' => [SyncFullStockToShopwiredJob::class, 60];
    }

    #[Test]
    public function stock_sync_lock_waits_fit_inside_their_job_timeouts(): void
    {
        $this->failLockWith(new LockTimeoutException());

        foreach ([new SyncDeltaStockToShopwiredJob(), new SyncFullStockToShopwiredJob()] as $index => $job) {
            $this->runThroughMiddleware($job);

            self::assertArrayHasKey($index, $this->lockWaits);
            self::assertLessThanOrEqual(\intdiv($job->timeout, 2), $this->lockWaits[$index]);
        }
    }

    /** @param class-string<SyncDeltaStockToShopwiredJob|SyncFullStockToShopwiredJob> $jobClass */
    #[Test]
    #[DataProvider('stockSyncJobs')]
    public function a_stock_sync_that_finds_the_lock_held_is_released_for_retry(string $jobClass, int $delay): void
    {
        $this->failLockWith(new LockTimeoutException());
        $job = new $jobClass();

        $this->runThroughMiddleware($job);

        $job->assertReleased($delay);
    }

    /** @param class-string<SyncDeltaStockToShopwiredJob|SyncFullStockToShopwiredJob> $jobClass */
    #[Test]
    #[TestWith([SyncDeltaStockToShopwiredJob::class])]
    #[TestWith([SyncFullStockToShopwiredJob::class])]
    public function a_stock_sync_whose_lock_store_fails_reports_the_failure(string $jobClass): void
    {
        $this->failLockWith(new RuntimeException('lock store down'));

        $this->expectException(LockAcquisitionException::class);

        $this->runThroughMiddleware(new $jobClass());
    }

    private function failLockWith(Exception $cause): void
    {
        $lockManager = Mockery::mock(LockManagerInterface::class);
        $lockManager->shouldReceive('withLock')
            ->andReturnUsing(function (string $name, int $timeoutSeconds) use ($cause): never {
                $this->lockWaits[] = $timeoutSeconds;

                throw new LockAcquisitionException($name, $timeoutSeconds, $cause);
            });

        $this->app->instance(LockManagerInterface::class, $lockManager);
    }

    private function runThroughMiddleware(SyncDeltaStockToShopwiredJob|SyncFullStockToShopwiredJob $job): void
    {
        $job->withFakeQueueInteractions();

        new Pipeline($this->app)
            ->send($job)
            ->through($job->middleware())
            ->then(fn(): mixed => $this->app->call([$job, 'handle']));
    }
}
