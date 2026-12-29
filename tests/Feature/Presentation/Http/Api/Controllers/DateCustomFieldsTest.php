<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\UpdateBrandCustomFieldsUseCase;
use App\Application\Catalog\UseCases\UpdateCategoryCustomFieldsUseCase;
use App\Application\Catalog\UseCases\UpdateProductCustomFieldsUseCase;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Domain\Catalog\Brand\ValueObjects\Brand;
use App\Domain\Catalog\Category\ValueObjects\Category;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductLinks;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\ProductViewMeta;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Shopwired\Clients\BrandUpdateClient;
use App\Infrastructure\Shopwired\Clients\CategoryUpdateClient;
use App\Infrastructure\Shopwired\Clients\ProductUpdateClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Concerns\AuthenticatesAsApprovedUser;
use Tests\TestCase;

#[CoversClass(UpdateProductCustomFieldsUseCase::class)]
#[CoversClass(UpdateCategoryCustomFieldsUseCase::class)]
#[CoversClass(UpdateBrandCustomFieldsUseCase::class)]
final class DateCustomFieldsTest extends TestCase
{
    use AuthenticatesAsApprovedUser;

    private const string DATE_FIELD = 'preorder_date';

    private const string DATE_TIME_FIELD = 'launch_at';

    /** Midnight Europe/London on 15 March 2027, in winter time: 2027-03-15T00:00:00Z. */
    private const int WINTER_MIDNIGHT = 1805068800;

    /** Midnight Europe/London on 15 July 2027, in summer time: 2027-07-14T23:00:00Z. */
    private const int SUMMER_MIDNIGHT = 1815606000;

    private ShopwiredTransportInterface&MockInterface $transport;

    private ProductRepositoryInterface&MockInterface $productRepository;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The update controllers also build ShopWired-backed sync use cases these tests never call.
        \config([
            'shopwired.api_key' => 'verify-placeholder',
            'shopwired.api_secret' => 'verify-placeholder',
        ]);

        $definitions = Mockery::mock(CustomFieldRepositoryInterface::class);
        $definitions->allows('findAll')->andReturn(self::definitions());
        $definitions->allows('findByItemType')->andReturnUsing(static fn(CustomFieldItemType $type): array => \array_values(
            \array_filter(self::definitions(), static fn(ConfiguredFieldDefinition $field): bool => $field->base->itemType === $type),
        ));
        $this->app->instance(CustomFieldRepositoryInterface::class, $definitions);

        $this->transport = Mockery::mock(ShopwiredTransportInterface::class);
        $this->bindShopwired();
    }

    #[Test]
    #[TestWith(['products'])]
    #[TestWith(['categories'])]
    #[TestWith(['brands'])]
    public function date_custom_field_is_sent_to_shopwired_as_a_timestamp(string $resource): void
    {
        $this->expectSentToShopwired($resource, [self::DATE_FIELD => self::WINTER_MIDNIGHT]);

        $this->save($resource, [self::DATE_FIELD => '2027-03-15']);
    }

    #[Test]
    #[TestWith(['2027-07-15'])]
    #[TestWith(['2027-07-15T00:00:00+01:00'])]
    #[TestWith(['2027-07-14T23:00:00Z'])]
    public function date_custom_field_in_summer_keeps_its_day(string $spelling): void
    {
        $this->expectSentToShopwired('products', [self::DATE_FIELD => self::SUMMER_MIDNIGHT]);

        $this->save('products', [self::DATE_FIELD => $spelling]);
    }

    #[Test]
    public function date_custom_field_sent_as_a_timestamp_is_still_accepted(): void
    {
        $this->expectSentToShopwired('products', [self::DATE_FIELD => self::SUMMER_MIDNIGHT]);

        $this->save('products', [self::DATE_FIELD => self::SUMMER_MIDNIGHT]);
    }

    #[Test]
    public function date_time_custom_field_keeps_its_time(): void
    {
        $this->expectSentToShopwired('products', [self::DATE_TIME_FIELD => self::SUMMER_MIDNIGHT + 52200]);

        $this->save('products', [self::DATE_TIME_FIELD => '2027-07-15T14:30:00+01:00']);
    }

    #[Test]
    public function date_returned_by_the_api_can_be_sent_back_unchanged(): void
    {
        $this->productRepository->expects('findDetailedProductView')->andReturn(self::productViewWithDate(self::SUMMER_MIDNIGHT));
        $returned = $this->asApprovedUser()->getJson('/api/products/42/custom-fields')->assertOk()->json('data');
        self::assertIsArray($returned);

        $this->expectSentToShopwired('products', [self::DATE_FIELD => self::SUMMER_MIDNIGHT]);

        $this->save('products', [self::DATE_FIELD => \array_column($returned, 'value', 'name')[self::DATE_FIELD]]);
    }

    #[Test]
    public function cleared_date_custom_field_is_sent_as_empty(): void
    {
        $this->expectSentToShopwired('products', [self::DATE_FIELD => '']);

        $this->save('products', [self::DATE_FIELD => null]);
    }

    /**
     * @param array<string, mixed> $customFields
     */
    private function save(string $resource, array $customFields): void
    {
        $this->asApprovedUser()
            ->putJson("/api/{$resource}/42/custom-fields", ['custom_fields' => $customFields])
            ->assertNoContent();
    }

    /**
     * @param array<string, int|string> $customFields
     */
    private function expectSentToShopwired(string $resource, array $customFields): void
    {
        $this->transport->expects('put')
            ->withArgs(static fn(string $endpoint, array $sent): bool => $endpoint === "{$resource}/42" && $sent === ['customFields' => $customFields])
            ->andReturn(new Response(new PsrResponse(200)));
    }

    private function bindShopwired(): void
    {
        $products = $this->mock(ProductClientInterface::class);
        $products->allows('getProductById')->andReturn(self::makeProduct());
        $categories = $this->mock(CategoryClientInterface::class);
        $categories->allows('getCategoryById')->andReturn(self::makeCategory());
        $brands = $this->mock(BrandClientInterface::class);
        $brands->allows('getBrandById')->andReturn(self::makeBrand());

        $this->productRepository = $this->mock(ProductRepositoryInterface::class);
        $this->productRepository->allows('save');
        $this->mock(CategoryRepositoryInterface::class)->allows('save');
        $this->mock(BrandRepositoryInterface::class)->allows('save');

        $this->app->instance(ProductUpdateClientInterface::class, new ProductUpdateClient($this->transport, $products));
        $this->app->instance(CategoryUpdateClientInterface::class, new CategoryUpdateClient($this->transport, $categories));
        $this->app->instance(BrandUpdateClientInterface::class, new BrandUpdateClient($this->transport, $brands));
    }

    /**
     * @return list<ConfiguredFieldDefinition>
     */
    private static function definitions(): array
    {
        return [
            self::definition(1, CustomFieldItemType::Product, self::DATE_FIELD, CustomFieldType::Date),
            self::definition(2, CustomFieldItemType::Category, self::DATE_FIELD, CustomFieldType::Date),
            self::definition(3, CustomFieldItemType::Brand, self::DATE_FIELD, CustomFieldType::Date),
            self::definition(4, CustomFieldItemType::Product, self::DATE_TIME_FIELD, CustomFieldType::DateTime),
        ];
    }

    private static function definition(int $id, CustomFieldItemType $itemType, string $name, CustomFieldType $type): ConfiguredFieldDefinition
    {
        return new ConfiguredFieldDefinition(
            internalId: new Uuid(\sprintf('00000000-0000-4000-8000-%012d', $id)),
            base: new CustomFieldDefinition(
                shopwiredId: $id,
                name: $name,
                type: $type,
                label: null,
                itemType: $itemType,
                sortOrder: null,
                allowedValues: null,
            ),
            generalSettings: null,
            productSettings: null,
        );
    }

    private static function productViewWithDate(int $timestamp): ProductView
    {
        return new ProductView(
            externalId: 42,
            sku: null,
            gtin: null,
            title: 'Product 42',
            description: null,
            slug: 'product-42',
            links: new ProductLinks(publicUrl: 'https://example.com/p/42', editWebsiteUrl: 'https://example.com/admin/p/42'),
            price: 9.99,
            costPrice: null,
            salePrice: null,
            rrp: null,
            effectivePrice: 9.99,
            isOnSale: false,
            profitMarginPercent: null,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: null,
            images: [],
            customFields: CustomFieldValueList::from([DateTimeCustomFieldValue::fromTimestamp(self::definitions()[0], $timestamp)]),
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
            meta: new ProductViewMeta([], null, null),
            hasAnySale: false,
            parentAvailableStock: 0,
            parentPhysicalStock: 0,
            derivationVariations: null,
        );
    }

    private static function makeProduct(): Product
    {
        return new Product(
            id: 42,
            sku: 'TEST-42',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test-product',
            price: 9.99,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 0,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: null,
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

    private static function makeCategory(): Category
    {
        return new Category(
            id: 42,
            createdAt: new DateTimeImmutable('2024-01-01'),
            title: 'Test Category',
            description: null,
            description2: null,
            slug: 'test-category',
            url: 'https://example.com/category/test-category',
            active: true,
            featured: false,
            tradeOnly: false,
            sortOrder: 0,
            metaTitle: null,
            metaDescription: null,
            metaKeywords: null,
            metaNoIndex: false,
        );
    }

    private static function makeBrand(): Brand
    {
        return new Brand(
            id: 42,
            createdAt: new DateTimeImmutable('2024-01-01'),
            title: 'Test Brand',
            description: null,
            slug: 'test-brand',
            url: 'https://example.com/brand/test-brand',
            active: true,
            featured: false,
            sortOrder: 0,
            metaTitle: null,
            metaKeywords: null,
            metaDescription: null,
        );
    }
}
