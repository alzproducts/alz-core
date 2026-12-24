<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\UseCases\AddProductToSaleUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Exceptions\SaleAppliedWithoutSettingsException;
use App\Domain\Catalog\Product\ValueObjects\Product;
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

        $productClient = Mockery::mock(ProductClientInterface::class);
        $productClient->allows('getProductById')->andReturn(self::product());
        $this->fieldUpdateClient = Mockery::mock(ProductFieldUpdateClientInterface::class);
        $this->productUpdateClient = Mockery::mock(ProductUpdateClientInterface::class);
        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class);

        $this->useCase = new AddProductToSaleUseCase(
            productClient: $productClient,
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
}
