<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Inventory\UseCases;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Application\Contracts\Inventory\SyncCursorRepositoryInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Enums\SyncCursorType;
use App\Application\Inventory\DTOs\StockLevelDeltaBatchDTO;
use App\Application\Inventory\DTOs\StockLevelDeltaDTO;
use App\Application\Inventory\Enums\LockName;
use App\Application\Inventory\UseCases\SyncDeltaStockToShopwiredUseCase;
use App\Application\Results\StockUpdateResult;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncDeltaStockToShopwiredUseCase::class)]
final class SyncDeltaStockToShopwiredUseCaseTest extends TestCase
{
    private StockDashboardsClientInterface&MockInterface $linnworksClient;

    private ProductStockRepositoryInterface&MockInterface $stockRepository;

    private SyncCursorRepositoryInterface&MockInterface $cursorRepository;

    private StockClientInterface&MockInterface $shopwiredClient;

    private LockManagerInterface&MockInterface $lockManager;

    private LoggerInterface&MockInterface $logger;

    private SyncDeltaStockToShopwiredUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->linnworksClient = Mockery::mock(StockDashboardsClientInterface::class);
        $this->stockRepository = Mockery::mock(ProductStockRepositoryInterface::class);
        $this->cursorRepository = Mockery::mock(SyncCursorRepositoryInterface::class);
        $this->shopwiredClient = Mockery::mock(StockClientInterface::class);
        $this->lockManager = Mockery::mock(LockManagerInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->lockManager->shouldReceive('withLock')
            ->andReturnUsing(static fn(string $name, int $timeout, int $hold, callable $callback) => $callback());

        $this->stockRepository->shouldReceive('getUnconfirmedPushSkus')->andReturn([])->byDefault();
        $this->stockRepository->shouldReceive('markPushUnconfirmed')->byDefault();

        $this->useCase = new SyncDeltaStockToShopwiredUseCase(
            $this->linnworksClient,
            $this->stockRepository,
            $this->cursorRepository,
            $this->shopwiredClient,
            $this->lockManager,
            $this->logger,
        );
    }

    #[Test]
    public function it_pushes_differences_and_advances_cursor_under_the_lock_shared_with_the_full_sync(): void
    {
        $cursor = new DateTimeImmutable('2026-03-12 10:00:00');
        $deltaDate = new DateTimeImmutable('2026-03-12 10:05:00');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->once()
            ->with(SyncCursorType::LinnworksStockDelta)
            ->andReturn($cursor);

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->once()
            ->andReturn(new StockLevelDeltaBatchDTO([
                new StockLevelDeltaDTO(Sku::fromTrusted('SKU-A'), 10, $deltaDate),
            ]));

        $this->stockRepository->shouldReceive('getStockLevelsFlooredAtZeroBySkus')
            ->once()
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 5),
            ]);

        $pushed = [new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10)];
        $this->stockRepository->shouldReceive('markPushUnconfirmed')
            ->once()
            ->with($pushed)
            ->globally()
            ->ordered();

        $this->shopwiredClient->shouldReceive('updateStockQuantity')
            ->once()
            ->globally()
            ->ordered()
            ->andReturn(new StockUpdateResult(pushed: $pushed));

        $this->stockRepository->shouldReceive('recordConfirmedPush')
            ->once()
            ->with($pushed);

        $this->cursorRepository->shouldReceive('updateLastSyncDate')
            ->once()
            ->with(SyncCursorType::LinnworksStockDelta, $deltaDate);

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

        $this->cursorRepository->shouldReceive('getLastSyncDate')->andReturn(new DateTimeImmutable('-5 minutes'));
        $this->cursorRepository->shouldReceive('updateLastSyncDate');
        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->andReturn(new StockLevelDeltaBatchDTO([new StockLevelDeltaDTO($sku, 10, new DateTimeImmutable('-1 minute'))]));
        $this->stockRepository->shouldReceive('getStockLevelsFlooredAtZeroBySkus')->andReturn([$level]);
        $this->stockRepository->shouldReceive('getUnconfirmedPushSkus')->andReturn([$sku]);
        $this->stockRepository->shouldReceive('recordConfirmedPush');

        $this->shopwiredClient->shouldReceive('updateStockQuantity')
            ->once()
            ->with([$level])
            ->andReturn(new StockUpdateResult(pushed: [$level]));

        $this->useCase->execute();
    }

    #[Test]
    public function it_returns_early_when_no_delta_changes(): void
    {
        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-12 10:00:00'));

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->once()
            ->andReturn(new StockLevelDeltaBatchDTO([]));

        $this->shopwiredClient->shouldNotReceive('updateStockQuantity');
        $this->cursorRepository->shouldNotReceive('updateLastSyncDate');

        $this->useCase->execute();
    }

    #[Test]
    public function delta_sync_does_not_push_a_quantity_older_than_one_stored_while_it_waited(): void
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
        $this->cursorRepository->shouldReceive('getLastSyncDate')->andReturn(new DateTimeImmutable('-5 minutes'));
        $this->cursorRepository->shouldReceive('updateLastSyncDate');
        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->andReturnUsing(static function () use ($sku, &$linnworksQuantity): StockLevelDeltaBatchDTO {
                return new StockLevelDeltaBatchDTO([new StockLevelDeltaDTO($sku, $linnworksQuantity, new DateTimeImmutable('-1 minute'))]);
            });
        $this->stockRepository->shouldReceive('getStockLevelsFlooredAtZeroBySkus')
            ->andReturnUsing(static function () use ($sku, &$localQuantity): array {
                return [new ItemStockLevel($sku, $localQuantity)];
            });

        $this->shopwiredClient->shouldNotReceive('updateStockQuantity');
        $this->stockRepository->shouldNotReceive('recordConfirmedPush');

        new SyncDeltaStockToShopwiredUseCase(
            $this->linnworksClient,
            $this->stockRepository,
            $this->cursorRepository,
            $this->shopwiredClient,
            $lockManager,
            $this->logger,
        )->execute();
    }

    #[Test]
    public function it_skips_push_when_no_differences_found(): void
    {
        $deltaDate = new DateTimeImmutable('2026-03-12 10:05:00');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-12 10:00:00'));

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->andReturn(new StockLevelDeltaBatchDTO([
                new StockLevelDeltaDTO(Sku::fromTrusted('SKU-A'), 10, $deltaDate),
            ]));

        $this->stockRepository->shouldReceive('getStockLevelsFlooredAtZeroBySkus')
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10),
            ]);

        $this->shopwiredClient->shouldNotReceive('updateStockQuantity');
        $this->stockRepository->shouldNotReceive('recordConfirmedPush');

        $this->cursorRepository->shouldReceive('updateLastSyncDate')
            ->once()
            ->with(SyncCursorType::LinnworksStockDelta, $deltaDate);

        $this->useCase->execute();
    }

    #[Test]
    public function it_uses_default_lookback_when_no_cursor_exists(): void
    {
        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(null);

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->once()
            ->withArgs(static function (DateTimeImmutable $since): bool {
                $diff = (new DateTimeImmutable())->getTimestamp() - $since->getTimestamp();

                return $diff >= 86_300 && $diff <= 86_500;
            })
            ->andReturn(new StockLevelDeltaBatchDTO([]));

        $this->useCase->execute();
    }

    #[Test]
    public function it_caps_stale_cursor_to_max_lookback(): void
    {
        $staleCursor = new DateTimeImmutable('-48 hours');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn($staleCursor);

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->once()
            ->withArgs(static function (DateTimeImmutable $since): bool {
                $diff = (new DateTimeImmutable())->getTimestamp() - $since->getTimestamp();

                return $diff >= 3_500 && $diff <= 3_700;
            })
            ->andReturn(new StockLevelDeltaBatchDTO([]));

        $this->logger->shouldReceive('info')
            ->once()
            ->withArgs(static fn(string $msg) => \str_contains($msg, 'stale'));

        $this->useCase->execute();
    }

    #[Test]
    public function it_uses_cursor_as_is_when_within_max_lookback(): void
    {
        $recentCursor = new DateTimeImmutable('-30 minutes');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn($recentCursor);

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->once()
            ->with($recentCursor)
            ->andReturn(new StockLevelDeltaBatchDTO([]));

        $this->useCase->execute();
    }

    #[Test]
    public function it_deduplicates_by_sku_keeping_newest_entry(): void
    {
        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-12 10:00:00'));

        $olderDate = new DateTimeImmutable('2026-03-12 10:01:00');
        $newerDate = new DateTimeImmutable('2026-03-12 10:02:00');

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->andReturn(new StockLevelDeltaBatchDTO([
                new StockLevelDeltaDTO(Sku::fromTrusted('SKU-A'), 5, $olderDate),
                new StockLevelDeltaDTO(Sku::fromTrusted('SKU-A'), 10, $newerDate),
            ]));

        $this->stockRepository->shouldReceive('getStockLevelsFlooredAtZeroBySkus')
            ->once()
            ->withArgs(static fn(array $skus): bool => \count($skus) === 1 && $skus[0]->value === 'SKU-A')
            ->andReturn([
                new ItemStockLevel(Sku::fromTrusted('SKU-A'), 3),
            ]);

        $this->shopwiredClient->shouldReceive('updateStockQuantity')
            ->once()
            ->withArgs(static fn(array $items): bool => \count($items) === 1 && $items[0]->quantity === 10)
            ->andReturn(new StockUpdateResult(pushed: [new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10)]));

        $this->stockRepository->shouldReceive('recordConfirmedPush')->once();

        $this->cursorRepository->shouldReceive('updateLastSyncDate')
            ->once()
            ->with(SyncCursorType::LinnworksStockDelta, $newerDate);

        $this->useCase->execute();
    }

    #[Test]
    public function it_keeps_newest_entry_and_cursor_when_rows_arrive_out_of_order(): void
    {
        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-12 10:00:00'));

        $olderDate = new DateTimeImmutable('2026-03-12 10:01:00');
        $newerDate = new DateTimeImmutable('2026-03-12 10:02:00');

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->andReturn(new StockLevelDeltaBatchDTO([
                new StockLevelDeltaDTO(Sku::fromTrusted('SKU-A'), 10, $newerDate),
                new StockLevelDeltaDTO(Sku::fromTrusted('SKU-A'), 5, $olderDate),
            ]));

        $this->stockRepository->shouldReceive('getStockLevelsFlooredAtZeroBySkus')
            ->andReturn([new ItemStockLevel(Sku::fromTrusted('SKU-A'), 3)]);

        $this->shopwiredClient->shouldReceive('updateStockQuantity')
            ->once()
            ->withArgs(static fn(array $items): bool => \count($items) === 1 && $items[0]->quantity === 10)
            ->andReturn(new StockUpdateResult(pushed: [new ItemStockLevel(Sku::fromTrusted('SKU-A'), 10)]));

        $this->stockRepository->shouldReceive('recordConfirmedPush')->once();

        $this->cursorRepository->shouldReceive('updateLastSyncDate')
            ->once()
            ->with(SyncCursorType::LinnworksStockDelta, $newerDate);

        $this->useCase->execute();
    }

    #[Test]
    public function it_skips_delta_skus_not_in_local_db(): void
    {
        $deltaDate = new DateTimeImmutable('2026-03-12 10:05:00');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-12 10:00:00'));

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->andReturn(new StockLevelDeltaBatchDTO([
                new StockLevelDeltaDTO(Sku::fromTrusted('NEW-SKU'), 10, $deltaDate),
            ]));

        $this->stockRepository->shouldReceive('getStockLevelsFlooredAtZeroBySkus')
            ->andReturn([]);

        $this->shopwiredClient->shouldNotReceive('updateStockQuantity');
        $this->stockRepository->shouldNotReceive('recordConfirmedPush');

        $this->cursorRepository->shouldReceive('updateLastSyncDate')
            ->once();

        $this->useCase->execute();
    }

    #[Test]
    public function it_updates_local_db_for_pushed_items_before_rethrowing_transport_failure(): void
    {
        $deltaDate = new DateTimeImmutable('2026-03-12 10:05:00');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-12 10:00:00'));

        $this->linnworksClient->shouldReceive('getStockLevelsSince')
            ->andReturn(new StockLevelDeltaBatchDTO([
                new StockLevelDeltaDTO(Sku::fromTrusted('SKU-A'), 10, $deltaDate),
                new StockLevelDeltaDTO(Sku::fromTrusted('SKU-B'), 20, $deltaDate),
            ]));

        $this->stockRepository->shouldReceive('getStockLevelsFlooredAtZeroBySkus')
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

        $this->cursorRepository->shouldNotReceive('updateLastSyncDate');

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->useCase->execute();
    }
}
