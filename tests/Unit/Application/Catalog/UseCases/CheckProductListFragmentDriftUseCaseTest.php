<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\Results\ProductListEntryDTO;
use App\Application\Catalog\Results\ProductListFragmentDTO;
use App\Application\Catalog\UseCases\CheckProductListFragmentDriftUseCase;
use App\Application\Contracts\Catalog\ProductListFragmentBodyRendererInterface;
use App\Application\Contracts\Catalog\ProductListFragmentStoreInterface;
use App\Application\Contracts\Catalog\ProductListReaderInterface;
use App\Application\Contracts\ErrorReporterInterface;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\Exceptions\ProductListFragmentDriftException;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Tests\TestCase;

#[CoversClass(CheckProductListFragmentDriftUseCase::class)]
final class CheckProductListFragmentDriftUseCaseTest extends TestCase
{
    private const string DRIFTED_PRODUCT_ID = '0b9a4f8e-3c1d-4e2a-9f6b-7d5c8a1e2b3f';

    private ProductListFragmentStoreInterface&MockInterface $store;

    private ProductListReaderInterface&MockInterface $reader;

    private ProductListFragmentBodyRendererInterface&MockInterface $renderer;

    private ErrorReporterInterface&MockInterface $errorReporter;

    private CheckProductListFragmentDriftUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Mockery::mock(ProductListFragmentStoreInterface::class);
        $this->reader = Mockery::mock(ProductListReaderInterface::class);
        $this->renderer = Mockery::mock(ProductListFragmentBodyRendererInterface::class);
        $this->errorReporter = Mockery::mock(ErrorReporterInterface::class);

        $this->useCase = new CheckProductListFragmentDriftUseCase(
            $this->store,
            $this->reader,
            $this->renderer,
            $this->errorReporter,
            Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing(),
        );
    }

    #[Test]
    public function check_rebuilds_each_shape_with_its_includes_and_counts_the_paired_fragments(): void
    {
        $this->store->expects('sample')->with(50)->andReturn([
            self::fragment('p1', 'none'),
            self::fragment('p2', 'inventory,stock'),
            self::fragment('p3', 'inventory,stock'),
        ]);
        $this->reader->expects('rebuild')->with(['p1'], [])->andReturn([self::entry('p1')]);
        $this->reader->expects('rebuild')
            ->with(['p2', 'p3'], [ProductInclude::Inventory, ProductInclude::Stock])
            ->andReturn([self::entry('p2')]);
        $this->renderer->allows('render')->andReturn('{"id":1}');
        $this->store->expects('deleteOrphans')->andReturn(1);

        $result = $this->useCase->check(50);

        self::assertSame(2, $result->checked);
        self::assertSame([], $result->drifted);
        self::assertSame(1, $result->orphansDeleted);
    }

    #[Test]
    public function check_rejects_a_shape_naming_an_unknown_include(): void
    {
        $this->store->expects('sample')->andReturn([self::fragment('p1', 'stock,bogus')]);
        $this->reader->expects('rebuild')->never();
        $this->store->expects('deleteOrphans')->never();

        $this->expectException(InvalidEnumValueException::class);

        $this->useCase->check(50);
    }

    #[Test]
    public function check_reports_and_deletes_a_fragment_whose_body_differs_under_a_matching_fingerprint(): void
    {
        $drifted = self::fragment(self::DRIFTED_PRODUCT_ID, 'none');
        $this->store->expects('sample')->andReturn([$drifted, self::fragment('p2', 'none')]);
        $this->reader->expects('rebuild')->andReturn([self::entry(self::DRIFTED_PRODUCT_ID), self::entry('p2')]);
        $this->renderer->expects('render')
            ->with(Mockery::on(static fn(ProductListEntryDTO $entry): bool => $entry->productId === self::DRIFTED_PRODUCT_ID))
            ->andReturn('{"id":2}');
        $this->renderer->expects('render')
            ->with(Mockery::on(static fn(ProductListEntryDTO $entry): bool => $entry->productId === 'p2'))
            ->andReturn('{"id":1}');
        $this->errorReporter->expects('report')->once()->with(
            Mockery::on(static fn(mixed $e): bool => $e instanceof ProductListFragmentDriftException && $e->productId->value === self::DRIFTED_PRODUCT_ID && $e->shape === 'none'),
            ['product_id' => self::DRIFTED_PRODUCT_ID, 'shape' => 'none'],
        );
        $this->store->expects('deleteMany')->once()->with([['productId' => self::DRIFTED_PRODUCT_ID, 'shape' => 'none']]);
        $this->store->expects('deleteOrphans')->andReturn(0);

        $result = $this->useCase->check(50);

        self::assertSame([$drifted], $result->drifted);
        self::assertSame(2, $result->checked);
    }

    #[Test]
    public function check_ignores_a_fragment_whose_fingerprint_changed(): void
    {
        $this->store->expects('sample')->andReturn([new ProductListFragmentDTO('p1', 'none', 'old-fingerprint', '{"id":9}')]);
        $this->reader->expects('rebuild')->andReturn([self::entry('p1')]);
        $this->renderer->expects('render')->never();
        $this->errorReporter->expects('report')->never();
        $this->store->expects('deleteMany')->never();
        $this->store->expects('deleteOrphans')->andReturn(0);

        self::assertSame([], $this->useCase->check(50)->drifted);
    }

    #[Test]
    public function check_returns_the_orphan_count_from_the_store(): void
    {
        $this->store->expects('sample')->andReturn([]);
        $this->store->expects('deleteOrphans')->andReturn(3);

        $result = $this->useCase->check(50);

        self::assertSame(3, $result->orphansDeleted);
        self::assertSame(0, $result->checked);
    }

    private static function fragment(string $productId, string $shape): ProductListFragmentDTO
    {
        return new ProductListFragmentDTO($productId, $shape, 'fp-' . $productId, '{"id":1}');
    }

    private static function entry(string $productId): ProductListEntryDTO
    {
        return new ProductListEntryDTO($productId, 'fp-' . $productId, null, new ReflectionClass(ProductView::class)->newInstanceWithoutConstructor());
    }
}
