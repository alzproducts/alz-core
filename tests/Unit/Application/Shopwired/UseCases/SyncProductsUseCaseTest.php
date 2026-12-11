<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Results\SaveManyResult;
use App\Application\Shopwired\UseCases\SyncProductsUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\ValueObjects\Product;
use DateTimeImmutable;
use Generator;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(SyncProductsUseCase::class)]
final class SyncProductsUseCaseTest extends TestCase
{
    private ProductClientInterface&MockInterface $productClient;

    private ProductRepositoryInterface&MockInterface $productRepository;

    private LoggerInterface&MockInterface $logger;

    private SyncProductsUseCase $useCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->productClient = Mockery::mock(ProductClientInterface::class);
        $this->productRepository = Mockery::mock(ProductRepositoryInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->useCase = new SyncProductsUseCase(
            $this->productClient,
            $this->productRepository,
            $this->logger,
        );
    }

    #[Test]
    public function execute_returns_empty_result_when_no_products_found(): void
    {
        $this->productClient
            ->shouldReceive('iterateProductBatches')
            ->once()
            ->andReturn($this->pages([]));

        $this->productRepository->shouldNotReceive('saveMany');

        $this->logger->shouldReceive('info')->once()->with('Starting full product sync from ShopWired');
        $this->logger->shouldReceive('info')->once()->with('Product sync completed: no products found in ShopWired');
        $this->logger->shouldReceive('info')->never()->with('Product sync completed', Mockery::any());

        $result = $this->useCase->execute();

        $this->assertTrue($result->isEmpty());
        $this->assertSame(0, $result->fetched);
        $this->assertSame(0, $result->saved);
        $this->assertSame(0, $result->failed);
        $this->assertSame([], $result->failedReferences);
    }

    #[Test]
    public function execute_flushes_partial_buffer_once_at_end(): void
    {
        $products = [$this->createProduct(1), $this->createProduct(2), $this->createProduct(3)];

        $this->productClient
            ->shouldReceive('iterateProductBatches')
            ->once()
            ->andReturn($this->pages([$products]));

        $this->productRepository
            ->shouldReceive('saveMany')
            ->once()
            ->with($products)
            ->andReturn(SaveManyResult::success(3));

        $this->logger->shouldReceive('debug')->once()->with('Fetched product page from API', [
            'page' => 1,
            'count' => 3,
            'buffer_size' => 3,
        ]);
        $this->logger->shouldReceive('debug')->once()->with('Flushing product batch to database', [
            'batch' => 'final',
            'count' => 3,
        ]);
        $this->logger->shouldReceive('info')->once()->with('Product sync completed', [
            'fetched' => 3,
            'saved' => 3,
            'failed' => 0,
        ]);
        $this->logger->shouldReceive('error')->never();

        $result = $this->useCase->execute();

        $this->assertSame(3, $result->fetched);
        $this->assertSame(3, $result->saved);
        $this->assertSame(0, $result->failed);
        $this->assertSame([], $result->failedReferences);
        $this->assertTrue($result->allSaved());
    }

    #[Test]
    public function execute_flushes_every_ten_pages_without_extra_final_flush(): void
    {
        $batchSizes = [];

        $this->productClient
            ->shouldReceive('iterateProductBatches')
            ->once()
            ->andReturn($this->pages($this->pagesOfProducts(10, 2)));

        $this->productRepository
            ->shouldReceive('saveMany')
            ->andReturnUsing(static function (array $products) use (&$batchSizes): SaveManyResult {
                $batchSizes[] = \count($products);

                return SaveManyResult::success(\count($products));
            });

        $this->logger->shouldReceive('debug')->once()->with('Flushing product batch to database', [
            'batch' => 10,
            'count' => 20,
        ]);
        $this->logger->shouldReceive('debug')->never()->with('Flushing product batch to database', [
            'batch' => 'final',
            'count' => Mockery::any(),
        ]);

        $result = $this->useCase->execute();

        $this->assertSame([20], $batchSizes);
        $this->assertSame(20, $result->fetched);
        $this->assertSame(20, $result->saved);
        $this->assertSame(0, $result->failed);
    }

    #[Test]
    public function execute_flushes_after_ten_pages_and_final_partial_buffer(): void
    {
        $batchSizes = [];
        $firstProductIds = [];

        $this->productClient
            ->shouldReceive('iterateProductBatches')
            ->once()
            ->andReturn($this->pages($this->pagesOfProducts(12, 1)));

        $this->productRepository
            ->shouldReceive('saveMany')
            ->andReturnUsing(static function (array $products) use (&$batchSizes, &$firstProductIds): SaveManyResult {
                $batchSizes[] = \count($products);
                $firstProductIds[] = $products[0]->id;

                return SaveManyResult::success(\count($products));
            });

        $this->logger->shouldReceive('debug')->times(12)->with('Fetched product page from API', Mockery::type('array'));
        $this->logger->shouldReceive('debug')->once()->with('Flushing product batch to database', [
            'batch' => 10,
            'count' => 10,
        ]);
        $this->logger->shouldReceive('debug')->once()->with('Flushing product batch to database', [
            'batch' => 'final',
            'count' => 2,
        ]);

        $result = $this->useCase->execute();

        $this->assertSame([10, 2], $batchSizes);
        $this->assertSame([1, 11], $firstProductIds);
        $this->assertSame(12, $result->fetched);
        $this->assertSame(12, $result->saved);
        $this->assertSame(0, $result->failed);
    }

    #[Test]
    public function execute_aggregates_totals_and_failed_references_across_flushes(): void
    {
        $saveResults = [
            new SaveManyResult(succeeded: 8, failed: 2, failedReferences: [3, 4]),
            new SaveManyResult(succeeded: 1, failed: 1, failedReferences: ['SKU-X']),
        ];

        $this->productClient
            ->shouldReceive('iterateProductBatches')
            ->once()
            ->andReturn($this->pages($this->pagesOfProducts(12, 1)));

        $this->productRepository
            ->shouldReceive('saveMany')
            ->twice()
            ->andReturnUsing(static function () use (&$saveResults): SaveManyResult {
                return \array_shift($saveResults);
            });

        $this->logger->shouldReceive('error')->once()->with('Failed to save some products to database', [
            'batch' => 10,
            'failed_count' => 2,
            'failed_ids' => [3, 4],
        ]);
        $this->logger->shouldReceive('error')->once()->with('Failed to save some products to database', [
            'batch' => 'final',
            'failed_count' => 1,
            'failed_ids' => ['SKU-X'],
        ]);
        $this->logger->shouldReceive('info')->once()->with('Product sync completed', [
            'fetched' => 12,
            'saved' => 9,
            'failed' => 3,
        ]);

        $result = $this->useCase->execute();

        $this->assertSame(12, $result->fetched);
        $this->assertSame(9, $result->saved);
        $this->assertSame(3, $result->failed);
        $this->assertSame([3, 4, 'SKU-X'], $result->failedReferences);
        $this->assertTrue($result->hasFailures());
    }

    #[Test]
    public function execute_does_not_log_error_when_save_has_no_failures(): void
    {
        $this->productClient
            ->shouldReceive('iterateProductBatches')
            ->once()
            ->andReturn($this->pages($this->pagesOfProducts(1, 2)));

        $this->productRepository
            ->shouldReceive('saveMany')
            ->once()
            ->andReturn(SaveManyResult::success(2));

        $this->logger->shouldReceive('error')->never();

        $result = $this->useCase->execute();

        $this->assertSame(2, $result->saved);
        $this->assertFalse($result->hasFailures());
    }

    #[Test]
    public function execute_logs_progress_after_every_fifth_flushed_batch(): void
    {
        $batchSizes = [];

        $this->productClient
            ->shouldReceive('iterateProductBatches')
            ->once()
            ->andReturn($this->pages($this->pagesOfProducts(50, 1)));

        $this->productRepository
            ->shouldReceive('saveMany')
            ->andReturnUsing(static function (array $products) use (&$batchSizes): SaveManyResult {
                $batchSizes[] = \count($products);

                return SaveManyResult::success(\count($products));
            });

        $this->logger->shouldReceive('info')->once()->with('Product sync progress', [
            'fetched' => 50,
            'saved' => 50,
            'failed' => 0,
        ]);
        $this->logger->shouldReceive('info')->once()->with('Product sync completed', [
            'fetched' => 50,
            'saved' => 50,
            'failed' => 0,
        ]);

        $result = $this->useCase->execute();

        $this->assertSame([10, 10, 10, 10, 10], $batchSizes);
        $this->assertSame(50, $result->fetched);
        $this->assertSame(50, $result->saved);
    }

    #[Test]
    public function execute_does_not_log_progress_before_fifth_flushed_batch(): void
    {
        $this->productClient
            ->shouldReceive('iterateProductBatches')
            ->once()
            ->andReturn($this->pages($this->pagesOfProducts(40, 1)));

        $this->productRepository
            ->shouldReceive('saveMany')
            ->times(4)
            ->andReturn(SaveManyResult::success(10));

        $this->logger->shouldReceive('info')->never()->with('Product sync progress', Mockery::any());

        $result = $this->useCase->execute();

        $this->assertSame(40, $result->fetched);
        $this->assertSame(40, $result->saved);
    }

    /**
     * @param list<list<Product>> $pages
     *
     * @return Generator<int, list<Product>, mixed, void>
     */
    private function pages(array $pages): Generator
    {
        foreach ($pages as $index => $products) {
            yield $index + 1 => $products;
        }
    }

    /**
     * Builds $pageCount pages of $perPage products each, with unique ascending ids.
     *
     * @return list<list<Product>>
     */
    private function pagesOfProducts(int $pageCount, int $perPage): array
    {
        $pages = [];
        $id = 1;

        for ($page = 0; $page < $pageCount; $page++) {
            $products = [];
            for ($i = 0; $i < $perPage; $i++) {
                $products[] = $this->createProduct($id++);
            }
            $pages[] = $products;
        }

        return $pages;
    }

    private function createProduct(int $id): Product
    {
        return new Product(
            id: $id,
            sku: "SKU-{$id}",
            gtin: null,
            title: "Product {$id}",
            description: null,
            slug: "product-{$id}",
            url: "https://shop.example.com/product-{$id}",
            price: 29.99,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 100,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: [],
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2025-01-01'),
            updatedAt: new DateTimeImmutable('2025-06-15'),
        );
    }
}
