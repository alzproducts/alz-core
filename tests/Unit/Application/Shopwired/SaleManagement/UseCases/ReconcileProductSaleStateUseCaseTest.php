<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\UseCases\ReconcileProductSaleStateUseCase;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Resolvers\SaleStateResolver;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductFieldUpdate;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(ReconcileProductSaleStateUseCase::class)]
final class ReconcileProductSaleStateUseCaseTest extends TestCase
{
    private const int PRODUCT_ID = 42;

    private const int SALE_CATEGORY_ID = 999;

    private const int OTHER_CATEGORY_ID = 5;

    private const array LEFTOVER_FIELDS = ['sale_reason' => 'Clearance'];

    private ProductClientInterface&MockInterface $productClient;

    private ProductRepositoryInterface&MockInterface $productRepo;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepo;

    /** @var list<string> every write, in order */
    private array $writes = [];

    private ReconcileProductSaleStateUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->productClient = Mockery::mock(ProductClientInterface::class);
        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->productRepo->allows('save')->andReturnUsing(function (Product $product): void {
            $this->writes[] = "local copy {$product->title}";
        });

        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class);
        $this->saleSettingsRepo->allows('findByProduct')->andReturnNull()->byDefault();
        $this->saleSettingsRepo->allows('save')->andReturnUsing(function (IntId $id, SaleSettings $settings): void {
            $this->writes[] = "settings {$settings->saleReason}";
        });
        $this->saleSettingsRepo->allows('deleteUnlessSaleStarting')->andReturnUsing(function (): void {
            $this->writes[] = 'delete settings unless starting';
        });

        $fieldUpdateClient = Mockery::mock(ProductFieldUpdateClientInterface::class);
        $fieldUpdateClient->allows('update')->andReturnUsing(function (int $id, ProductFieldUpdate $update): void {
            $this->writes[] = 'categories ' . \json_encode($update->value, \JSON_THROW_ON_ERROR);
        });
        $productUpdateClient = Mockery::mock(ProductUpdateClientInterface::class);
        $productUpdateClient->allows('updateCustomFields')->andReturnUsing(function (int $id, array $fields): void {
            $this->writes[] = 'fields ' . \json_encode($fields, \JSON_THROW_ON_ERROR);
        });

        $this->useCase = new ReconcileProductSaleStateUseCase(
            productRepo: $this->productRepo,
            saleSettingsRepo: $this->saleSettingsRepo,
            saleState: new SaleStateResolver(),
            fieldUpdateClient: $fieldUpdateClient,
            productUpdateClient: $productUpdateClient,
            productSync: new ProductSyncService($this->productClient, $this->productRepo),
            logger: new NullLogger(),
            saleCategoryId: self::SALE_CATEGORY_ID,
        );
    }

    #[Test]
    public function a_product_that_agrees_is_neither_refreshed_nor_corrected(): void
    {
        $this->productRepo->allows('getProduct')->andReturn(self::product('local', onSale: false));
        $this->productClient->shouldNotReceive('getProductById');

        $this->reconcile();

        self::assertSame([], $this->writes);
    }

    #[Test]
    public function refreshes_the_product_before_clearing_sale_fields(): void
    {
        $this->productRepo->allows('getProduct')->andReturn(self::product('local', onSale: false, rawCustomFields: self::LEFTOVER_FIELDS));
        $this->productClient->expects('getProductById')->with(self::PRODUCT_ID)->andReturn(self::product('live', onSale: false));

        $this->reconcile();

        self::assertSame(['local copy live'], $this->writes);
    }

    #[Test]
    public function a_product_shopwired_no_longer_has_is_left_alone(): void
    {
        $this->productRepo->allows('getProduct')->andReturn(self::product('local', onSale: false, rawCustomFields: self::LEFTOVER_FIELDS));
        $this->productClient->expects('getProductById')->andThrow(new ResourceNotAvailableException('ShopWired', 'Product', self::PRODUCT_ID));

        $this->reconcile();

        self::assertSame([], $this->writes);
    }

    #[Test]
    public function a_product_no_longer_stored_is_left_alone(): void
    {
        $this->productRepo->allows('getProduct')->andThrow(new RecordNotFoundException('Product', self::PRODUCT_ID));
        $this->productClient->shouldNotReceive('getProductById');

        $this->reconcile();

        self::assertSame([], $this->writes);
    }

    #[Test]
    public function a_new_sale_gets_its_settings_then_its_category_then_its_fields(): void
    {
        $this->productRepo->allows('getProduct')->andReturn(self::product('local', onSale: true));
        $this->productClient->allows('getProductById')->andReturn(
            self::product('live', onSale: true, rawCustomFields: ['sale_date_start' => 1777590000]),
            self::product('corrected', onSale: true),
        );

        $this->reconcile();

        self::assertSame([
            'local copy live',
            'settings Reconciliation',
            'categories [5,999]',
            'fields {"sale_reason":"Reconciliation"}',
            'local copy corrected',
        ], $this->writes);
    }

    #[Test]
    public function an_ended_sale_loses_its_category_then_its_fields_then_its_settings(): void
    {
        $this->productRepo->allows('getProduct')->andReturn(self::product('local', onSale: true));
        $this->saleSettingsRepo->allows('findByProduct')->andReturn(new SaleSettings(saleReason: 'Clearance'));
        $this->productClient->allows('getProductById')->andReturn(
            self::product('live', onSale: false, categoryIds: [self::OTHER_CATEGORY_ID, self::SALE_CATEGORY_ID], rawCustomFields: self::LEFTOVER_FIELDS),
            self::product('corrected', onSale: false),
        );

        $this->reconcile();

        self::assertSame([
            'local copy live',
            'categories [5]',
            'fields {"sale_reason":""}',
            'delete settings unless starting',
            'local copy corrected',
        ], $this->writes);
    }

    private function reconcile(): void
    {
        $this->useCase->execute(IntId::from(self::PRODUCT_ID));
    }

    /**
     * @param list<int> $categoryIds
     * @param array<string, mixed> $rawCustomFields
     */
    private static function product(
        string $title,
        bool $onSale,
        array $categoryIds = [self::OTHER_CATEGORY_ID],
        array $rawCustomFields = [],
    ): Product {
        return new Product(
            id: self::PRODUCT_ID,
            sku: 'SALE',
            gtin: null,
            title: $title,
            description: null,
            slug: 'sale-product',
            url: '/sale-product',
            price: 20.0,
            costPrice: null,
            salePrice: $onSale ? 15.0 : null,
            comparePrice: null,
            stock: 1,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: $categoryIds,
            variations: null,
            images: [],
            rawCustomFields: $rawCustomFields,
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2026-01-01'),
            updatedAt: new DateTimeImmutable('2026-01-01'),
        );
    }
}
