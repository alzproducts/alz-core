<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Inventory\UseCases;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Inventory\Enums\LockName;
use App\Application\Inventory\UseCases\SyncFullStockToShopwiredUseCase;
use App\Application\Results\StockUpdateResult;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncFullStockToShopwiredUseCase::class)]
final class SyncFullStockToShopwiredUseCaseTest extends TestCase
{
    private StockDashboardsClientInterface&MockInterface $linnworksClient;

    private ProductStockRepositoryInterface&MockInterface $stockRepository;

    private StockClientInterface&MockInterface $shopwiredClient;

    private LockManagerInterface&MockInterface $lockManager;

    private LoggerInterface&MockInterface $logger;

    private SyncFullStockToShopwiredUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->linnworksClient = Mockery::mock(StockDashboardsClientInterface::class);
        $this->stockRepository = Mockery::mock(ProductStockRepositoryInterface::class);
        $this->shopwiredClient = Mockery::mock(StockClientInterface::class);
        $this->lockManager = Mockery::mock(LockManagerInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->lockManager->shouldReceive('withLock')
            ->andReturnUsing(static fn(string $name, int $timeout, int $hold, callable $callback) => $callback());

        $this->stockRepository->shouldReceive('getUnconfirmedPushSkus')->andReturn([])->byDefault();
        $this->stockRepository->shouldReceive('markPushUnconfirmed')->byDefault();

        $this->useCase = new SyncFullStockToShopwiredUseCase(
            $this->linnworksClient,
            $this->stockRepository,
            $this->shopwiredClient,
            $this->lockManager,
            $this->logger,
        );
    }

    #[Test]
    public function it_pushes_differences_under_the_stock_sync_lock_it_shares_with_the_delta_sync(): void
    {
        $this->linnworksClient->shouldReceive('getAllStockLevels')
            ->once()
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10),
                new ItemStockLevel(Sku::fromTrusted('SKU-B'), 20),
            ]);

        $this->stockRepository->shouldReceive('getAllStockLevelsFlooredAtZero')
            ->once()
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 5),
                new ItemStockLevel(Sku::fromTrusted('SKU-B'), 20),
            ]);

        $pushed = [new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10)];

        $this->stockRepository->shouldReceive('markPushUnconfirmed')
            ->once()
            ->with($pushed)
            ->globally()
            ->ordered();

        $this->shopwiredClient->shouldReceive('updateStockQuantity')
            ->once()
            ->withArgs(static fn(array $items): bool => \count($items) === 1 && $items[0]->sku->value === 'SKU-A' && $items[0]->quantity === 10)
            ->globally()
            ->ordered()
            ->andReturn(new StockUpdateResult(pushed: $pushed));

        $this->stockRepository->shouldReceive('recordConfirmedPush')
            ->once()
            ->with($pushed);

        $this->useCase->execute();

        $this->lockManager->shouldHaveReceived('withLock')
            ->once()
            ->with(LockName::StockSync->value, Mockery::any(), Mockery::any(), Mockery::any());
    }

    #[Test]
    public function an_unconfirmed_sku_is_pushed_even_when_the_numbers_match(): void
    {
        $sku = Sku::fromTrusted('SKU-A');
        $level = new ItemStockLevel($sku, 10);

        $this->linnworksClient->shouldReceive('getAllStockLevels')->andReturn([$level]);
        $this->stockRepository->shouldReceive('getAllStockLevelsFlooredAtZero')->andReturn([$level]);
        $this->stockRepository->shouldReceive('getUnconfirmedPushSkus')->andReturn([$sku]);
        $this->stockRepository->shouldReceive('recordConfirmedPush');

        $this->shopwiredClient->shouldReceive('updateStockQuantity')
            ->once()
            ->with([$level])
            ->andReturn(new StockUpdateResult(pushed: [$level]));

        $this->useCase->execute();
    }

    #[Test]
    public function full_sync_does_not_push_a_quantity_older_than_one_stored_while_it_waited(): void
    {
        $sku = Sku::fromTrusted('SKU-A');
        $linnworksQuantity = 10;
        $localQuantity = 10;
        $lockManager = Mockery::mock(LockManagerInterface::class);
        $lockManager->shouldReceive('withLock')->andReturnUsing(
            static function (string $name, int $timeout, int $hold, callable $callback) use (&$linnworksQuantity, &$localQuantity): mixed {
                $linnworksQuantity = $localQuantity = 7;

                return $callback();
            },
        );
        $this->linnworksClient->shouldReceive('getAllStockLevels')
            ->andReturnUsing(static function () use ($sku, &$linnworksQuantity): array {
                return [new ItemStockLevel($sku, $linnworksQuantity)];
            });
        $this->stockRepository->shouldReceive('getAllStockLevelsFlooredAtZero')
            ->andReturnUsing(static function () use ($sku, &$localQuantity): array {
                return [new ItemStockLevel($sku, $localQuantity)];
            });

        $this->shopwiredClient->shouldNotReceive('updateStockQuantity');
        $this->stockRepository->shouldNotReceive('recordConfirmedPush');

        new SyncFullStockToShopwiredUseCase(
            $this->linnworksClient,
            $this->stockRepository,
            $this->shopwiredClient,
            $lockManager,
            $this->logger,
        )->execute();
    }

    #[Test]
    public function it_logs_and_returns_when_no_differences_found(): void
    {
        $this->linnworksClient->shouldReceive('getAllStockLevels')
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10),
            ]);

        $this->stockRepository->shouldReceive('getAllStockLevelsFlooredAtZero')
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10),
            ]);

        $this->shopwiredClient->shouldNotReceive('updateStockQuantity');
        $this->stockRepository->shouldNotReceive('recordConfirmedPush');

        $this->logger->shouldReceive('info')
            ->withArgs(static fn(string $msg) => \str_contains($msg, 'no differences'))
            ->once();

        $this->useCase->execute();
    }

    #[Test]
    public function it_skips_linnworks_skus_not_in_local_db(): void
    {
        $this->linnworksClient->shouldReceive('getAllStockLevels')
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('LINNWORKS-ONLY'), 10),
            ]);

        $this->stockRepository->shouldReceive('getAllStockLevelsFlooredAtZero')
            ->andReturn([]);

        $this->shopwiredClient->shouldNotReceive('updateStockQuantity');

        $this->useCase->execute();
    }

    #[Test]
    public function it_handles_multiple_differences_in_large_catalogue(): void
    {
        $linnworksStock = [];
        $localStock = [];

        for ($i = 0; $i < 50; $i++) {
            $sku = Sku::fromTrusted("SKU-{$i}");
            $linnworksStock[] = new ItemStockLevel($sku, $i * 2);
            $localStock[] = new ItemStockLevel($sku, $i < 25 ? 0 : $i * 2);
        }

        $this->linnworksClient->shouldReceive('getAllStockLevels')
            ->andReturn($linnworksStock);

        $this->stockRepository->shouldReceive('getAllStockLevelsFlooredAtZero')
            ->andReturn($localStock);

        $this->shopwiredClient->shouldReceive('updateStockQuantity')
            ->once()
            ->withArgs(static fn(array $items): bool => \count($items) === 24)
            ->andReturnUsing(static fn(array $items) => new StockUpdateResult(pushed: $items));

        $this->stockRepository->shouldReceive('recordConfirmedPush')->once();

        $this->useCase->execute();
    }

    #[Test]
    public function it_updates_local_db_for_pushed_items_before_rethrowing_transport_failure(): void
    {
        $this->linnworksClient->shouldReceive('getAllStockLevels')
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10),
                new ItemStockLevel(Sku::fromTrusted('SKU-B'), 20),
            ]);

        $this->stockRepository->shouldReceive('getAllStockLevelsFlooredAtZero')
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 5),
                new ItemStockLevel(Sku::fromTrusted('SKU-B'), 15),
            ]);

        $pushed = [new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10)];
        $transportFailure = new ExternalServiceUnavailableException('Shopwired');

        $this->shopwiredClient->shouldReceive('updateStockQuantity')
            ->once()
            ->andReturn(new StockUpdateResult(pushed: $pushed, transportFailures: [$transportFailure]));

        $this->stockRepository->shouldReceive('recordConfirmedPush')
            ->once()
            ->with($pushed);

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->useCase->execute();
    }

    #[Test]
    public function it_does_not_update_local_db_when_no_items_pushed(): void
    {
        $this->linnworksClient->shouldReceive('getAllStockLevels')
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10),
            ]);

        $this->stockRepository->shouldReceive('getAllStockLevelsFlooredAtZero')
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 5),
            ]);

        $transportFailure = new ExternalServiceUnavailableException('Shopwired');

        $this->shopwiredClient->shouldReceive('updateStockQuantity')
            ->once()
            ->andReturn(new StockUpdateResult(pushed: [], transportFailures: [$transportFailure]));

        $this->stockRepository->shouldNotReceive('recordConfirmedPush');

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->useCase->execute();
    }
}
