<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\UseCases\AddProductToSaleUseCase;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\Product\Enums\FreeDeliveryType;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\Exceptions\SaleAppliedWithoutSettingsException;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductLinks;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\ProductViewMeta;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(AddProductToSaleUseCase::class)]
#[Group('bypass-finals')]
final class AddProductToSaleUseCaseTest extends TestCase
{
    private const int PRODUCT_ID = 42;

    private const int SALE_CATEGORY_ID = 999;

    private ProductRepositoryInterface&MockInterface $productRepo;

    private ProductFieldUpdateClientInterface&MockInterface $fieldUpdateClient;

    private ProductUpdateClientInterface&MockInterface $productUpdateClient;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepo;

    private ProductSyncService&MockInterface $productSync;

    private AddProductToSaleUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $productClient = Mockery::mock(ProductClientInterface::class);
        $productClient->allows('getProductById')->andReturn(self::product());
        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->productRepo->allows('findDetailedProductView')->andReturn(self::productView())->byDefault();
        $this->fieldUpdateClient = Mockery::mock(ProductFieldUpdateClientInterface::class);
        $this->productUpdateClient = Mockery::mock(ProductUpdateClientInterface::class);
        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class);
        $this->productSync = Mockery::mock(ProductSyncService::class);

        $this->useCase = new AddProductToSaleUseCase(
            productClient: $productClient,
            productRepo: $this->productRepo,
            fieldUpdateClient: $this->fieldUpdateClient,
            productUpdateClient: $this->productUpdateClient,
            saleSettingsRepo: $this->saleSettingsRepo,
            productSync: $this->productSync,
            saleCategoryId: self::SALE_CATEGORY_ID,
            logger: new NullLogger(),
        );
    }

    #[Test]
    public function it_adds_the_sale_category_and_the_stored_sale_fields_then_refreshes_the_local_copy(): void
    {
        $startDate = new DateTimeImmutable('2026-05-01');
        $settings = new SaleSettings(saleReason: 'Clearance', saleStartDate: $startDate);
        $this->saleSettingsRepo->allows('findByProduct')->andReturn($settings);
        $this->fieldUpdateClient->expects('update')->with(self::PRODUCT_ID, Mockery::any());
        $this->productUpdateClient->expects('updateCustomFields')->with(self::PRODUCT_ID, SaleSettings::toCustomFieldsArray($settings, $startDate))->ordered();
        $this->productSync->expects('refreshById')->with(self::PRODUCT_ID)->ordered();

        $this->useCase->execute(IntId::from(self::PRODUCT_ID));
    }

    #[Test]
    public function missing_sale_settings_still_apply_the_sale_with_default_fields_then_fail_naming_that(): void
    {
        $this->saleSettingsRepo->allows('findByProduct')->andReturnNull();
        $this->fieldUpdateClient->expects('update')->with(self::PRODUCT_ID, Mockery::any());
        $this->productUpdateClient->expects('updateCustomFields')->with(self::PRODUCT_ID, Mockery::on(
            static fn(array $fields): bool => $fields === SaleSettings::toCustomFieldsArray(null, new DateTimeImmutable()),
        ));
        $this->productSync->expects('refreshById')->with(self::PRODUCT_ID);

        try {
            $this->useCase->execute(IntId::from(self::PRODUCT_ID));
            self::fail('Expected SaleAppliedWithoutSettingsException');
        } catch (SaleAppliedWithoutSettingsException $e) {
            self::assertSame(self::PRODUCT_ID, $e->productId);
        }
    }

    #[Test]
    public function copying_settings_keeps_the_running_sale_start_date(): void
    {
        $settings = new SaleSettings(saleReason: 'Clearance', saleEndDate: new DateTimeImmutable('2026-12-31'));
        $this->useProductStartedOn('2026-05-01');
        $this->saleSettingsRepo->allows('findByProduct')->andReturn($settings);

        $fields = $this->writtenSaleFields();

        self::assertArrayNotHasKey(SaleCustomField::DateStart->value, $fields);
        self::assertSame(
            new DateTimeImmutable('2026-12-31 00:00', new DateTimeZone('Europe/London'))->getTimestamp(),
            $fields[SaleCustomField::DateEnd->value],
        );
    }

    #[Test]
    public function a_start_date_in_the_settings_replaces_the_running_sale_start_date(): void
    {
        $this->useProductStartedOn('2026-05-01');
        $this->saleSettingsRepo->allows('findByProduct')
            ->andReturn(new SaleSettings(saleReason: 'Clearance', saleStartDate: new DateTimeImmutable('2026-06-01')));

        self::assertSame(
            new DateTimeImmutable('2026-06-01 00:00', new DateTimeZone('Europe/London'))->getTimestamp(),
            $this->writtenSaleFields()[SaleCustomField::DateStart->value],
        );
    }

    private function useProductStartedOn(string $startDate): void
    {
        $definition = new ConfiguredFieldDefinition(
            internalId: new Uuid('00000000-0000-4000-8000-000000000001'),
            base: new CustomFieldDefinition(
                shopwiredId: 1,
                name: SaleCustomField::DateStart->value,
                type: CustomFieldType::Date,
                label: 'Sale start',
                itemType: CustomFieldItemType::Product,
                sortOrder: 1,
                allowedValues: null,
            ),
            generalSettings: null,
            productSettings: null,
        );

        $this->productRepo->allows('findDetailedProductView')->with(Mockery::type(IntId::class), [ProductInclude::CustomFields])->andReturn(
            self::productView(CustomFieldValueList::from([DateTimeCustomFieldValue::fromDateString($definition, $startDate)])),
        );
    }

    /**
     * @return array<string, string|int>
     */
    private function writtenSaleFields(): array
    {
        $written = [];
        $this->fieldUpdateClient->allows('update');
        $this->productSync->allows('refreshById');
        $this->productUpdateClient->expects('updateCustomFields')->andReturnUsing(
            static function (int $productId, array $fields) use (&$written): void {
                $written = $fields;
            },
        );

        $this->useCase->execute(IntId::from(self::PRODUCT_ID));

        return $written;
    }

    private static function product(): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: 'SIMPLE',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test-product',
            price: 10.00,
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
            variations: [],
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

    private static function productView(?CustomFieldValueList $customFields = null): ProductView
    {
        return new ProductView(
            externalId: self::PRODUCT_ID,
            sku: 'SIMPLE',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            links: new ProductLinks(
                publicUrl: 'https://example.com/test-product',
                editWebsiteUrl: 'https://admin.myshopwired.uk/business/manage-ecommerce-add-product/42',
            ),
            price: 10.00,
            costPrice: null,
            salePrice: null,
            rrp: null,
            effectivePrice: 10.00,
            isOnSale: false,
            profitMarginPercent: null,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: [],
            images: [],
            customFields: $customFields ?? CustomFieldValueList::empty(),
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
            meta: new ProductViewMeta([], null, null),
            hasAnySale: true,
            parentAvailableStock: 0,
            parentPhysicalStock: 0,
            derivationVariations: [],
            freeDelivery: FreeDeliveryType::None,
        );
    }
}
