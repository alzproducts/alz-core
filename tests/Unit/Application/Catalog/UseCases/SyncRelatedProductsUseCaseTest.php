<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\UseCases\SyncRelatedProductsUseCase;
use App\Application\Contracts\Catalog\ProductViewQueryRepositoryInterface;
use App\Application\Contracts\Catalog\RelatedProductsAlgorithmParamsRepositoryInterface;
use App\Application\Contracts\Catalog\RelatedProductsQueryRepositoryInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Domain\Catalog\RelatedProducts\ValueObjects\RelatedProductsAlgorithmParams;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\ValueObjects\IntId;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncRelatedProductsUseCase::class)]
final class SyncRelatedProductsUseCaseTest extends TestCase
{
    private RelatedProductsAlgorithmParamsRepositoryInterface&MockInterface $paramsRepo;

    private RelatedProductsQueryRepositoryInterface&MockInterface $queryRepo;

    private ProductViewQueryRepositoryInterface&MockInterface $stateRepo;

    private ShopwiredSyncDispatcherInterface&MockInterface $dispatcher;

    private LoggerInterface&MockInterface $logger;

    private SyncRelatedProductsUseCase $useCase;

    /** @var array<int, list<int>> */
    private array $dispatched = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->paramsRepo = Mockery::mock(RelatedProductsAlgorithmParamsRepositoryInterface::class);
        $this->queryRepo = Mockery::mock(RelatedProductsQueryRepositoryInterface::class);
        $this->stateRepo = Mockery::mock(ProductViewQueryRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(ShopwiredSyncDispatcherInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->dispatcher->allows('dispatchRelatedProductsUpdate')->andReturnUsing(
            /** @param list<IntId> $related */
            function (IntId $productId, array $related): void {
                $this->dispatched[$productId->value] = \array_map(static fn(IntId $id): int => $id->value, $related);
            },
        );

        $this->useCase = new SyncRelatedProductsUseCase(
            $this->paramsRepo,
            $this->queryRepo,
            $this->stateRepo,
            $this->dispatcher,
            $this->logger,
        );
    }

    #[Test]
    public function dispatches_only_products_whose_related_list_changed(): void
    {
        $this->sync(
            desired: [1 => [10, 11], 2 => [20, 21]],
            current: [1 => [10, 11], 2 => [20, 22]],
        );

        self::assertSame([2 => [20, 21]], $this->dispatched);
    }

    #[Test]
    public function dispatches_a_product_that_had_no_related_products(): void
    {
        $this->sync(desired: [3 => [30]], current: []);

        self::assertSame([3 => [30]], $this->dispatched);
    }

    #[Test]
    public function clears_the_related_products_of_a_product_no_longer_computed(): void
    {
        $this->sync(desired: [], current: [4 => [40, 41]]);

        self::assertSame([4 => []], $this->dispatched);
    }

    #[Test]
    public function a_changed_order_counts_as_a_change(): void
    {
        $this->sync(desired: [5 => [51, 50]], current: [5 => [50, 51]]);

        self::assertSame([5 => [51, 50]], $this->dispatched);
    }

    #[Test]
    public function logs_each_product_once_as_dispatched_or_unchanged(): void
    {
        $this->logger->expects('info')->with('SyncRelatedProducts: dispatched updates', [
            'total_products' => 3,
            'dispatched_count' => 2,
            'unchanged_count' => 1,
        ]);

        $this->sync(
            desired: [1 => [10], 2 => [20]],
            current: [1 => [10], 3 => [30]],
        );
    }

    #[Test]
    public function missing_algorithm_params_stop_the_sync_before_anything_is_computed(): void
    {
        $failure = new ResourceNotFoundException('Database', 'RelatedProductsAlgorithmParams', 'active');
        $this->paramsRepo->expects('getActiveParams')->andThrow($failure);
        $this->queryRepo->shouldNotReceive('computeRelatedProducts');

        try {
            $this->useCase->execute();
            self::fail('Expected ResourceNotFoundException');
        } catch (ResourceNotFoundException $e) {
            self::assertSame($failure, $e);
        }

        self::assertSame([], $this->dispatched);
    }

    /**
     * @param array<int, list<int>> $desired
     * @param array<int, list<int>> $current
     */
    private function sync(array $desired, array $current): void
    {
        $params = new RelatedProductsAlgorithmParams(
            categoryWeight: 1.0,
            titleWeight: 1.0,
            popularityWeight: 1.0,
            maxResults: 5,
            minContentScore: 0.0,
            defaultPopularity: 1.0,
            excludeCompareList: false,
        );
        $this->paramsRepo->expects('getActiveParams')->andReturn($params);
        $this->queryRepo->expects('computeRelatedProducts')->with($params)->andReturn(self::toIds($desired));
        $this->stateRepo->expects('getCurrentRelatedProducts')->andReturn(self::toIds($current));

        $this->useCase->execute();
    }

    /**
     * @param array<int, list<int>> $related
     *
     * @return array<int, list<IntId>>
     */
    private static function toIds(array $related): array
    {
        return \array_map(
            static fn(array $ids): array => \array_map(static fn(int $id): IntId => IntId::from($id), $ids),
            $related,
        );
    }
}
