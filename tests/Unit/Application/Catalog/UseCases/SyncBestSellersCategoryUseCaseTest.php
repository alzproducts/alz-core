<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\UseCases\SyncBestSellersCategoryUseCase;
use App\Application\Contracts\Catalog\BestSellersRankingStateQueryRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Domain\Catalog\Category\ValueObjects\CategoryLinks;
use App\Domain\Catalog\Category\ValueObjects\CategoryView;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncBestSellersCategoryUseCase::class)]
final class SyncBestSellersCategoryUseCaseTest extends TestCase
{
    private const int LIMIT = 50;

    private const int CATEGORY_ID = 777;

    private BestSellersRankingStateQueryRepositoryInterface&MockInterface $rankingRepo;

    private ProductRepositoryInterface&MockInterface $productRepo;

    private CategoryRepositoryInterface&MockInterface $categoryRepo;

    private ShopwiredSyncDispatcherInterface&MockInterface $dispatcher;

    private LoggerInterface&MockInterface $logger;

    private SyncBestSellersCategoryUseCase $useCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rankingRepo = Mockery::mock(BestSellersRankingStateQueryRepositoryInterface::class);
        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->categoryRepo = Mockery::mock(CategoryRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class);

        $this->useCase = new SyncBestSellersCategoryUseCase(
            $this->rankingRepo,
            $this->productRepo,
            $this->categoryRepo,
            $this->dispatcher,
            $this->logger,
            self::LIMIT,
            self::CATEGORY_ID,
        );
    }

    #[Test]
    public function execute_throws_when_best_sellers_category_is_inactive(): void
    {
        $this->logger->shouldReceive('info')
            ->once()
            ->with('SyncBestSellersCategory: starting', ['category_id' => self::CATEGORY_ID, 'limit' => self::LIMIT]);

        $this->expectCategoryLookup(active: false);

        $this->rankingRepo->shouldNotReceive('findTopRankedProductIds');
        $this->productRepo->shouldNotReceive('findExternalIdsInCategory');
        $this->dispatcher->shouldNotReceive('dispatchCategoryMembershipUpdate');

        try {
            $this->useCase->execute();
            self::fail('Expected ResourceNotFoundException');
        } catch (ResourceNotFoundException $e) {
            self::assertSame('Category', $e->resourceType);
            self::assertSame(self::CATEGORY_ID, $e->resourceId);
        }
    }

    #[Test]
    public function execute_skips_when_no_ranking_snapshot_exists(): void
    {
        $this->logger->shouldReceive('info')
            ->once()
            ->with('SyncBestSellersCategory: starting', ['category_id' => self::CATEGORY_ID, 'limit' => self::LIMIT]);
        $this->logger->shouldReceive('info')
            ->once()
            ->with('SyncBestSellersCategory: no ranking snapshot yet — skipping');

        $this->expectCategoryLookup(active: true);

        $this->rankingRepo->shouldReceive('findTopRankedProductIds')
            ->once()
            ->with(self::LIMIT)
            ->andReturn([]);

        $this->productRepo->shouldNotReceive('findExternalIdsInCategory');
        $this->dispatcher->shouldNotReceive('dispatchCategoryMembershipUpdate');

        $this->useCase->execute();
    }

    #[Test]
    public function execute_adds_missing_top_products_and_removes_stale_members(): void
    {
        $this->expectStartLog();
        $this->expectCategoryLookup(active: true);

        $this->rankingRepo->shouldReceive('findTopRankedProductIds')
            ->once()
            ->with(self::LIMIT)
            ->andReturn([10, 20, 30, 40]);

        $this->productRepo->shouldReceive('findExternalIdsInCategory')
            ->once()
            ->with(self::CATEGORY_ID)
            ->andReturn([30, 40, 50, 60]);

        $calls = $this->captureDispatches();

        $this->logger->shouldReceive('info')
            ->once()
            ->with('SyncBestSellersCategory: dispatched membership updates', ['add_count' => 2, 'remove_count' => 2]);

        $this->useCase->execute();

        self::assertSame([
            ['product' => 10, 'add' => [self::CATEGORY_ID], 'remove' => []],
            ['product' => 20, 'add' => [self::CATEGORY_ID], 'remove' => []],
            ['product' => 50, 'add' => [], 'remove' => [self::CATEGORY_ID]],
            ['product' => 60, 'add' => [], 'remove' => [self::CATEGORY_ID]],
        ], $calls->all);
    }

    #[Test]
    public function execute_dispatches_nothing_when_category_already_matches_top_products(): void
    {
        $this->expectStartLog();
        $this->expectCategoryLookup(active: true);

        $this->rankingRepo->shouldReceive('findTopRankedProductIds')
            ->once()
            ->with(self::LIMIT)
            ->andReturn([1, 2, 3]);

        $this->productRepo->shouldReceive('findExternalIdsInCategory')
            ->once()
            ->with(self::CATEGORY_ID)
            ->andReturn([3, 2, 1]);

        $this->dispatcher->shouldNotReceive('dispatchCategoryMembershipUpdate');

        $this->logger->shouldReceive('info')
            ->once()
            ->with('SyncBestSellersCategory: dispatched membership updates', ['add_count' => 0, 'remove_count' => 0]);

        $this->useCase->execute();
    }

    #[Test]
    public function execute_only_adds_when_category_is_empty(): void
    {
        $this->expectStartLog();
        $this->expectCategoryLookup(active: true);

        $this->rankingRepo->shouldReceive('findTopRankedProductIds')
            ->once()
            ->with(self::LIMIT)
            ->andReturn([5, 6]);

        $this->productRepo->shouldReceive('findExternalIdsInCategory')
            ->once()
            ->with(self::CATEGORY_ID)
            ->andReturn([]);

        $calls = $this->captureDispatches();

        $this->logger->shouldReceive('info')
            ->once()
            ->with('SyncBestSellersCategory: dispatched membership updates', ['add_count' => 2, 'remove_count' => 0]);

        $this->useCase->execute();

        self::assertSame([
            ['product' => 5, 'add' => [self::CATEGORY_ID], 'remove' => []],
            ['product' => 6, 'add' => [self::CATEGORY_ID], 'remove' => []],
        ], $calls->all);
    }

    #[Test]
    public function execute_only_removes_when_current_members_are_superset_of_top_products(): void
    {
        $this->expectStartLog();
        $this->expectCategoryLookup(active: true);

        $this->rankingRepo->shouldReceive('findTopRankedProductIds')
            ->once()
            ->with(self::LIMIT)
            ->andReturn([1]);

        $this->productRepo->shouldReceive('findExternalIdsInCategory')
            ->once()
            ->with(self::CATEGORY_ID)
            ->andReturn([1, 2]);

        $calls = $this->captureDispatches();

        $this->logger->shouldReceive('info')
            ->once()
            ->with('SyncBestSellersCategory: dispatched membership updates', ['add_count' => 0, 'remove_count' => 1]);

        $this->useCase->execute();

        self::assertSame([
            ['product' => 2, 'add' => [], 'remove' => [self::CATEGORY_ID]],
        ], $calls->all);
    }

    private function expectStartLog(): void
    {
        $this->logger->shouldReceive('info')
            ->once()
            ->with('SyncBestSellersCategory: starting', ['category_id' => self::CATEGORY_ID, 'limit' => self::LIMIT]);
    }

    private function expectCategoryLookup(bool $active): void
    {
        $this->categoryRepo->shouldReceive('findCategoryForApi')
            ->once()
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === self::CATEGORY_ID))
            ->andReturn(new CategoryView(
                id: IntId::from(self::CATEGORY_ID),
                title: 'Best Sellers',
                slug: 'best-sellers',
                links: new CategoryLinks('https://example.test/best-sellers', 'https://example.test/admin/best-sellers'),
                active: $active,
                featured: false,
                sortOrder: 0,
                metaTitle: null,
                metaDescription: null,
                image: null,
                createdAt: new DateTimeImmutable('2026-01-01'),
            ));
    }

    /**
     * Records each membership dispatch as plain ints, in call order.
     */
    private function captureDispatches(): object
    {
        $calls = new class {
            /** @var list<array{product: int, add: list<int>, remove: list<int>}> */
            public array $all = [];
        };

        $this->dispatcher->shouldReceive('dispatchCategoryMembershipUpdate')
            ->andReturnUsing(static function (IntId $productId, array $add, array $remove) use ($calls): void {
                $calls->all[] = [
                    'product' => $productId->value,
                    'add' => \array_map(static fn(IntId $id): int => $id->value, $add),
                    'remove' => \array_map(static fn(IntId $id): int => $id->value, $remove),
                ];
            });

        return $calls;
    }
}
