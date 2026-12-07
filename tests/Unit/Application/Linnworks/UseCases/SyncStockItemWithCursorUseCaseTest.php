<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Linnworks\UseCases;

use App\Application\Contracts\Inventory\SyncCursorRepositoryInterface;
use App\Application\Contracts\Linnworks\LinnworksSyncDispatcherInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Enums\SyncCursorType;
use App\Application\Linnworks\DTOs\ModifiedStockItemDTO;
use App\Application\Linnworks\DTOs\ModifiedStockItemsPageDTO;
use App\Application\Linnworks\UseCases\SyncStockItemWithCursorUseCase;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(SyncStockItemWithCursorUseCase::class)]
final class SyncStockItemWithCursorUseCaseTest extends TestCase
{
    private StockDashboardsClientInterface&MockInterface $dashboardsClient;

    private SyncCursorRepositoryInterface&MockInterface $cursorRepository;

    private LinnworksSyncDispatcherInterface&MockInterface $dispatcher;

    private LoggerInterface&MockInterface $logger;

    private SyncStockItemWithCursorUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->dashboardsClient = Mockery::mock(StockDashboardsClientInterface::class);
        $this->cursorRepository = Mockery::mock(SyncCursorRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(LinnworksSyncDispatcherInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->useCase = new SyncStockItemWithCursorUseCase(
            $this->dashboardsClient,
            $this->cursorRepository,
            $this->dispatcher,
            $this->logger,
        );
    }

    #[Test]
    public function it_returns_early_when_no_modified_items(): void
    {
        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->once()
            ->with(SyncCursorType::LinnworksStockItemFull)
            ->andReturn(new DateTimeImmutable('2026-03-15 10:00:00'));

        $this->dashboardsClient->shouldReceive('getModifiedStockItemIdsSince')
            ->once()
            ->andReturn(new ModifiedStockItemsPageDTO([], truncated: false));

        $this->cursorRepository->shouldNotReceive('updateLastSyncDate');

        $this->logger->shouldReceive('info')
            ->once()
            ->withArgs(static fn(string $msg): bool => \str_contains($msg, 'no changes since cursor'));

        $this->useCase->execute();
    }

    #[Test]
    public function it_dispatches_bulk_sync_when_the_page_is_truncated(): void
    {
        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-15 10:00:00'));

        $this->dashboardsClient->shouldReceive('getModifiedStockItemIdsSince')
            ->once()
            ->andReturn(new ModifiedStockItemsPageDTO($this->createModifiedItems(3), truncated: true));

        $this->dispatcher->shouldNotReceive('dispatchStockItemSync');

        $this->dispatcher->shouldReceive('dispatchFullStockItemsSync')
            ->once();

        $this->cursorRepository->shouldReceive('updateLastSyncDate')
            ->once()
            ->withArgs(static function (SyncCursorType $type, DateTimeImmutable $date): bool {
                $diff = \abs((new DateTimeImmutable())->getTimestamp() - $date->getTimestamp());

                return $type === SyncCursorType::LinnworksStockItemFull && $diff <= 5;
            });

        $this->logger->shouldReceive('warning')
            ->once()
            ->withArgs(static fn(string $msg): bool => \str_contains($msg, 'hit the query limit'));

        $this->useCase->execute();
    }

    #[Test]
    public function it_dispatches_per_item_jobs_and_advances_cursor(): void
    {
        $cursor = new DateTimeImmutable('-1 hour');
        $newestDate = new DateTimeImmutable('-30 minutes');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn($cursor);

        $items = [
            new ModifiedStockItemDTO(
                new Guid('00000000-0000-0000-0000-000000000001'),
                new DateTimeImmutable('2026-03-15 10:03:00'),
            ),
            new ModifiedStockItemDTO(
                new Guid('00000000-0000-0000-0000-000000000002'),
                $newestDate,
            ),
        ];

        $this->dashboardsClient->shouldReceive('getModifiedStockItemIdsSince')
            ->once()
            ->with($cursor)
            ->andReturn(new ModifiedStockItemsPageDTO($items, truncated: false));

        $this->dispatcher->shouldReceive('dispatchStockItemSync')
            ->twice();

        $this->cursorRepository->shouldReceive('updateLastSyncDate')
            ->once()
            ->with(SyncCursorType::LinnworksStockItemFull, $newestDate);

        $this->logger->shouldReceive('info')
            ->once()
            ->withArgs(static fn(string $msg, array $ctx = []): bool => \str_contains($msg, 'completed')
                && $ctx['dispatched'] === 2);

        $this->useCase->execute();
    }

    #[Test]
    public function it_dispatches_single_item_job_and_advances_cursor(): void
    {
        $itemDate = new DateTimeImmutable('2026-03-15 10:03:00');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-15 10:00:00'));

        $this->dashboardsClient->shouldReceive('getModifiedStockItemIdsSince')
            ->andReturn(new ModifiedStockItemsPageDTO([
                new ModifiedStockItemDTO(new Guid('00000000-0000-0000-0000-000000000001'), $itemDate),
            ], truncated: false));

        $this->dispatcher->shouldReceive('dispatchStockItemSync')
            ->once();

        $this->cursorRepository->shouldReceive('updateLastSyncDate')
            ->once()
            ->with(SyncCursorType::LinnworksStockItemFull, $itemDate);

        $this->useCase->execute();
    }

    #[Test]
    public function it_advances_cursor_to_the_newest_date_whatever_the_row_order(): void
    {
        $newestDate = new DateTimeImmutable('2026-03-15 10:09:00');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-15 10:00:00'));

        $this->dashboardsClient->shouldReceive('getModifiedStockItemIdsSince')
            ->andReturn(new ModifiedStockItemsPageDTO([
                new ModifiedStockItemDTO(new Guid('00000000-0000-0000-0000-000000000001'), $newestDate),
                new ModifiedStockItemDTO(new Guid('00000000-0000-0000-0000-000000000002'), new DateTimeImmutable('2026-03-15 10:01:00')),
            ], truncated: false));

        $this->dispatcher->shouldReceive('dispatchStockItemSync')->twice();

        $this->cursorRepository->shouldReceive('updateLastSyncDate')
            ->once()
            ->with(SyncCursorType::LinnworksStockItemFull, $newestDate);

        $this->useCase->execute();
    }

    #[Test]
    public function it_advances_cursor_once_jobs_are_dispatched_but_not_when_dispatch_fails(): void
    {
        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(new DateTimeImmutable('2026-03-15 10:00:00'));

        $this->dashboardsClient->shouldReceive('getModifiedStockItemIdsSince')
            ->andReturn(new ModifiedStockItemsPageDTO($this->createModifiedItems(2), truncated: false));

        $this->dispatcher->shouldReceive('dispatchStockItemSync')
            ->andThrow(new RuntimeException('queue down'));

        $this->cursorRepository->shouldNotReceive('updateLastSyncDate');

        $this->expectException(RuntimeException::class);

        $this->useCase->execute();
    }

    #[Test]
    public function it_uses_default_lookback_when_no_cursor_exists(): void
    {
        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn(null);

        $this->dashboardsClient->shouldReceive('getModifiedStockItemIdsSince')
            ->once()
            ->withArgs(static function (DateTimeImmutable $since): bool {
                $diff = (new DateTimeImmutable())->getTimestamp() - $since->getTimestamp();

                return $diff >= 86_300 && $diff <= 86_500;
            })
            ->andReturn(new ModifiedStockItemsPageDTO([], truncated: false));

        $this->useCase->execute();
    }

    #[Test]
    public function it_caps_stale_cursor_to_max_lookback(): void
    {
        $staleCursor = new DateTimeImmutable('-7 days');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn($staleCursor);

        $this->dashboardsClient->shouldReceive('getModifiedStockItemIdsSince')
            ->once()
            ->withArgs(static function (DateTimeImmutable $since): bool {
                $diff = (new DateTimeImmutable())->getTimestamp() - $since->getTimestamp();

                return $diff >= 172_700 && $diff <= 172_900;
            })
            ->andReturn(new ModifiedStockItemsPageDTO([], truncated: false));

        $this->logger->shouldReceive('info')
            ->once()
            ->with('Stock item cursor sync: cursor is stale, capping lookback window', Mockery::type('array'));
        $this->logger->shouldNotReceive('warning');

        $this->useCase->execute();
    }

    #[Test]
    public function it_uses_cursor_as_is_when_within_max_lookback(): void
    {
        $recentCursor = new DateTimeImmutable('-2 hours');

        $this->cursorRepository->shouldReceive('getLastSyncDate')
            ->andReturn($recentCursor);

        $this->dashboardsClient->shouldReceive('getModifiedStockItemIdsSince')
            ->once()
            ->with($recentCursor)
            ->andReturn(new ModifiedStockItemsPageDTO([], truncated: false));

        $this->useCase->execute();
    }

    /**
     * @return list<ModifiedStockItemDTO>
     */
    private function createModifiedItems(int $count): array
    {
        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $items[] = new ModifiedStockItemDTO(
                new Guid(\sprintf('00000000-0000-0000-0000-%012d', $i)),
                new DateTimeImmutable(\sprintf('2026-03-15 10:%02d:%02d', (int) ($i / 60), $i % 60)),
            );
        }

        return $items;
    }
}
