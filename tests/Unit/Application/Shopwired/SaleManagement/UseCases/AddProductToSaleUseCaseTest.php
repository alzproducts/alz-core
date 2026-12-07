<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\UseCases\AddProductToSaleUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\FreeDeliveryType;
use App\Domain\Catalog\Product\Exceptions\SaleAppliedWithoutSettingsException;
use App\Domain\Catalog\Product\ValueObjects\ProductLinks;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\ProductViewMeta;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(AddProductToSaleUseCase::class)]
final class AddProductToSaleUseCaseTest extends TestCase
{
    private const int PRODUCT_ID = 42;

    private const int SALE_CATEGORY_ID = 999;

    private ProductFieldUpdateClientInterface&MockInterface $fieldUpdateClient;

    private ProductUpdateClientInterface&MockInterface $productUpdateClient;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepo;

    private AddProductToSaleUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $productRepo->allows('findDetailedProductView')->andReturn(self::productView());
        $this->fieldUpdateClient = Mockery::mock(ProductFieldUpdateClientInterface::class);
        $this->productUpdateClient = Mockery::mock(ProductUpdateClientInterface::class);
        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class);

        $this->useCase = new AddProductToSaleUseCase(
            productRepo: $productRepo,
            fieldUpdateClient: $this->fieldUpdateClient,
            productUpdateClient: $this->productUpdateClient,
            saleSettingsRepo: $this->saleSettingsRepo,
            saleCategoryId: self::SALE_CATEGORY_ID,
            logger: new NullLogger(),
        );
    }

    #[Test]
    public function it_adds_the_sale_category_and_the_stored_sale_fields(): void
    {
        $startDate = new DateTimeImmutable('2026-05-01');
        $settings = new SaleSettings(saleReason: 'Clearance', saleStartDate: $startDate);
        $this->saleSettingsRepo->allows('findByProduct')->andReturn($settings);
        $this->fieldUpdateClient->expects('update')->with(self::PRODUCT_ID, Mockery::any());
        $this->productUpdateClient->expects('updateCustomFields')->with(self::PRODUCT_ID, SaleSettings::toCustomFieldsArray($settings, $startDate));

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

        try {
            $this->useCase->execute(IntId::from(self::PRODUCT_ID));
            self::fail('Expected SaleAppliedWithoutSettingsException');
        } catch (SaleAppliedWithoutSettingsException $e) {
            self::assertSame(self::PRODUCT_ID, $e->productId);
        }
    }

    private static function productView(): ProductView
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
            customFields: CustomFieldValueList::empty(),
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
