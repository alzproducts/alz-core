<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\UseCases\RefreshProductViewUseCase;
use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\StockItemRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Linnworks\UseCases\SyncStockItemBatchUseCase;
use App\Application\Results\SaveManyResult;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Inventory\ValueObjects\Dimensions;
use App\Domain\Inventory\ValueObjects\StockItemFull;
use App\Domain\Inventory\ValueObjects\Weight;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(RefreshProductViewUseCase::class)]
final class RefreshProductViewUseCaseTest extends TestCase
{
    private const int PRODUCT_ID = 123456;

    private ProductClientInterface&MockInterface $productClient;

    private ProductRepositoryInterface&MockInterface $products;

    private InventoryClientInterface&MockInterface $inventory;

    private StockItemRepositoryInterface&MockInterface $stockItems;

    private RefreshProductViewUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->productClient = Mockery::mock(ProductClientInterface::class);
        $this->products = Mockery::mock(ProductRepositoryInterface::class);
        $this->inventory = Mockery::mock(InventoryClientInterface::class);
        $this->stockItems = Mockery::mock(StockItemRepositoryInterface::class);

        $logger = new NullLogger();
        $this->useCase = new RefreshProductViewUseCase(
            new ProductSyncService($this->productClient, $this->products),
            $this->inventory,
            new SyncStockItemBatchUseCase($this->inventory, $this->stockItems, $logger),
            $logger,
        );
    }

    #[Test]
    public function saves_the_product_and_syncs_the_stock_item_of_every_sku_it_sells(): void
    {
        $this->shopwiredReturns(self::product('MASTER-1', variationSku: 'VAR-1'));
        $master = new Guid('11111111-1111-4111-8111-111111111111');
        $variation = new Guid('22222222-2222-4222-8222-222222222222');
        $fetched = [self::stockItem($master, 'MASTER-1'), self::stockItem($variation, 'VAR-1')];
        $this->inventory->expects('resolveStockItemIds')
            ->with(Mockery::on(static fn(array $skus): bool => \array_map(static fn(Sku $sku): string => $sku->value, $skus) === ['MASTER-1', 'VAR-1']))
            ->andReturn(['MASTER-1' => $master, 'VAR-1' => $variation]);
        $this->inventory->expects('getStockItemsFullByIds')->with([$master, $variation])->andReturn($fetched);
        $this->stockItems->expects('saveMany')->with($fetched)->andReturn(SaveManyResult::success(2));

        $this->useCase->execute(IntId::from(self::PRODUCT_ID));
    }

    #[Test]
    public function a_product_without_any_sku_is_refused_before_linnworks_is_asked(): void
    {
        $this->shopwiredReturns(self::product(sku: null));
        $this->inventory->shouldNotReceive('resolveStockItemIds');

        $this->assertRefusedForMissing('product SKUs');
    }

    #[Test]
    public function a_product_with_no_sku_in_linnworks_is_refused_and_syncs_no_stock(): void
    {
        $this->shopwiredReturns(self::product('MASTER-1'));
        $this->inventory->expects('resolveStockItemIds')->andReturn([]);
        $this->inventory->shouldNotReceive('getStockItemsFullByIds');
        $this->stockItems->shouldNotReceive('saveMany');

        $this->assertRefusedForMissing('Linnworks stock items');
    }

    private function shopwiredReturns(Product $product): void
    {
        $this->productClient->expects('getProductById')->with(self::PRODUCT_ID)->andReturn($product);
        $this->products->expects('save')->with($product);
    }

    private function assertRefusedForMissing(string $dataType): void
    {
        try {
            $this->useCase->execute(IntId::from(self::PRODUCT_ID));
        } catch (MissingRequiredDataException $e) {
            self::assertSame($dataType, $e->dataType);

            return;
        }

        self::fail('The refresh was not refused');
    }

    private static function product(?string $sku, ?string $variationSku = null): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: $sku,
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: 10.00,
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
            variations: $variationSku === null ? [] : [self::variation($variationSku)],
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
        );
    }

    private static function stockItem(Guid $id, string $sku): StockItemFull
    {
        return new StockItemFull(
            stockItemId: $id->value,
            sku: $sku,
            title: "Item {$sku}",
            barcode: '',
            quantity: 0,
            available: 0,
            inOrder: 0,
            due: 0,
            minimumLevel: 0,
            jit: false,
            purchasePrice: 0.0,
            retailPrice: 0.0,
            taxRate: null,
            weight: Weight::zero(),
            dimensions: Dimensions::zero(),
            isComposite: false,
            categoryId: '00000000-0000-0000-0000-000000000000',
            categoryName: 'Default',
        );
    }

    private static function variation(string $sku): ProductVariation
    {
        return new ProductVariation(
            id: 9,
            productExternalId: self::PRODUCT_ID,
            sku: $sku,
            priceOverride: null,
            costPrice: null,
            salePrice: null,
            stock: 5,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }
}
