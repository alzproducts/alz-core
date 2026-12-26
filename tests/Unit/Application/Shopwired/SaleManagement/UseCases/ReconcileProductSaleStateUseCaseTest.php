<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\UseCases\ReconcileProductSaleStateUseCase;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\AbstractCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use Mockery;
use Mockery\Matcher\Closure as ClosureMatcher;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(ReconcileProductSaleStateUseCase::class)]
#[Group('bypass-finals')]
final class ReconcileProductSaleStateUseCaseTest extends TestCase
{
    private const int PRODUCT_ID = 42;

    private const int SALE_CATEGORY_ID = 999;

    private const string SALE_START = '2026-03-23';

    private const string SALE_END = '2099-12-31';

    private ProductClientInterface&MockInterface $productClient;

    private ProductRepositoryInterface&MockInterface $productRepo;

    private SaleReconciliationDispatcherInterface&MockInterface $dispatcher;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepo;

    private ReconcileProductSaleStateUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->productClient = Mockery::mock(ProductClientInterface::class);
        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(SaleReconciliationDispatcherInterface::class);
        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class);

        $this->useCase = new ReconcileProductSaleStateUseCase(
            productRepo: $this->productRepo,
            dispatcher: $this->dispatcher,
            saleSettingsRepo: $this->saleSettingsRepo,
            productSync: new ProductSyncService($this->productClient, $this->productRepo),
            logger: new NullLogger(),
            saleCategoryId: self::SALE_CATEGORY_ID,
        );
    }

    #[Test]
    public function a_product_that_agrees_is_neither_refreshed_nor_corrected(): void
    {
        $this->productRepo->allows('hasSaleStateDrift')->andReturnFalse();
        $this->productClient->shouldNotReceive('getProductById');
        $this->expectNoCorrection();

        $this->reconcile();
    }

    #[Test]
    public function removes_sale_fields_left_after_a_sale(): void
    {
        $this->driftedBeforeAndAfterRefresh(self::createView(hasAnySale: false, categoryIds: [], customFields: [
            self::stringField('sale_reason', 'Clearance'),
        ]));

        $this->expectRemoval();

        $this->reconcile();
    }

    #[Test]
    public function removes_a_product_with_no_sale_price_from_the_sale_category(): void
    {
        $this->driftedBeforeAndAfterRefresh(self::createView(hasAnySale: false, categoryIds: [self::SALE_CATEGORY_ID]));

        $this->expectRemoval();

        $this->reconcile();
    }

    #[Test]
    public function refreshes_the_product_before_clearing_sale_fields(): void
    {
        $saleFieldsInLocalCopy = true;
        $this->productRepo->allows('hasSaleStateDrift')->andReturnUsing(static function () use (&$saleFieldsInLocalCopy): bool {
            return $saleFieldsInLocalCopy;
        });
        $refreshed = Mockery::mock(Product::class);
        $this->productClient->expects('getProductById')->with(self::PRODUCT_ID)->andReturn($refreshed);
        $this->productRepo->expects('save')->with($refreshed)->andReturnUsing(static function () use (&$saleFieldsInLocalCopy): void {
            $saleFieldsInLocalCopy = false;
        });
        $this->expectNoCorrection();

        $this->reconcile();
    }

    #[Test]
    public function a_product_shopwired_no_longer_has_is_left_alone(): void
    {
        $this->productRepo->allows('hasSaleStateDrift')->andReturnTrue();
        $this->productClient->expects('getProductById')->andThrow(new ResourceNotAvailableException('ShopWired', 'Product', self::PRODUCT_ID));
        $this->expectNoCorrection();

        $this->reconcile();
    }

    #[Test]
    public function adds_a_missing_settings_row_for_a_product_on_sale(): void
    {
        $this->driftedBeforeAndAfterRefresh(self::createView(hasAnySale: true, categoryIds: [self::SALE_CATEGORY_ID], customFields: [
            self::stringField('sale_reason', 'Clearance'),
            self::stringField('sale_comments', 'End of line'),
            self::dateField('sale_date_start', new DateTimeImmutable(self::SALE_START)),
            self::dateField('sale_date_end', new DateTimeImmutable(self::SALE_END)),
            self::stringField('sale_ends_stock', '10'),
        ]));

        $this->saleSettingsRepo->allows('findByProduct')->andReturnNull();
        $this->expectSavedSettings(new SaleSettings(
            saleReason: 'Clearance',
            saleComments: 'End of line',
            saleStartDate: new DateTimeImmutable(self::SALE_START),
            saleEndDate: new DateTimeImmutable(self::SALE_END),
            saleEndsStock: 10,
        ));
        $this->expectAddition();

        $this->reconcile();
    }

    #[Test]
    public function a_missing_settings_row_without_a_sale_reason_gets_a_fallback_reason_and_keeps_the_start_date(): void
    {
        $this->driftedBeforeAndAfterRefresh(self::createView(hasAnySale: true, categoryIds: [], customFields: [
            self::dateField('sale_date_start', new DateTimeImmutable(self::SALE_START)),
        ]));

        $this->saleSettingsRepo->allows('findByProduct')->andReturnNull();
        $this->expectSavedSettings(new SaleSettings(
            saleReason: 'Reconciliation',
            saleStartDate: new DateTimeImmutable(self::SALE_START),
        ));
        $this->expectAddition();

        $this->reconcile();
    }

    #[Test]
    public function a_product_on_sale_outside_the_sale_category_keeps_its_settings_row(): void
    {
        $this->driftedBeforeAndAfterRefresh(self::createView(hasAnySale: true, categoryIds: []));

        $this->saleSettingsRepo->allows('findByProduct')->andReturn(new SaleSettings(saleReason: 'Flash Sale'));
        $this->saleSettingsRepo->shouldNotReceive('save');
        $this->expectAddition();

        $this->reconcile();
    }

    private function reconcile(): void
    {
        $this->useCase->execute(IntId::from(self::PRODUCT_ID));
    }

    private function driftedBeforeAndAfterRefresh(ProductView $view): void
    {
        $this->productRepo->allows('hasSaleStateDrift')->with(self::productIdArgument(), self::SALE_CATEGORY_ID)->andReturnTrue();
        $this->productClient->allows('getProductById')->andReturn(Mockery::mock(Product::class));
        $this->productRepo->allows('save');
        $this->productRepo->allows('findDetailedProductView')
            ->with(self::productIdArgument(), [ProductInclude::CustomFields])
            ->andReturn($view);
    }

    private function expectNoCorrection(): void
    {
        $this->saleSettingsRepo->shouldNotReceive('save');
        $this->dispatcher->shouldNotReceive('dispatchAddToSale');
        $this->dispatcher->shouldNotReceive('dispatchRemoveFromSale');
    }

    private function expectAddition(): void
    {
        $this->dispatcher->expects('dispatchAddToSale')->with(self::productIdArgument());
        $this->dispatcher->shouldNotReceive('dispatchRemoveFromSale');
    }

    private function expectRemoval(): void
    {
        $this->dispatcher->expects('dispatchRemoveFromSale')->with(self::productIdArgument());
        $this->dispatcher->shouldNotReceive('dispatchAddToSale');
    }

    private function expectSavedSettings(SaleSettings $expected): void
    {
        $this->saleSettingsRepo->expects('save')->with(
            self::productIdArgument(),
            Mockery::on(static fn(SaleSettings $saved): bool => $saved->toArray() === $expected->toArray()),
        );
    }

    private static function productIdArgument(): ClosureMatcher
    {
        return Mockery::on(static fn(IntId $id): bool => $id->value === self::PRODUCT_ID);
    }

    /**
     * @param list<int> $categoryIds
     * @param list<AbstractCustomFieldValue> $customFields
     */
    private static function createView(bool $hasAnySale, array $categoryIds, array $customFields = []): ProductView&MockInterface
    {
        $view = Mockery::mock(ProductView::class);
        $view->id = IntId::from(self::PRODUCT_ID);
        $view->hasAnySale = $hasAnySale;
        $view->categoryIds = \array_map(static fn(int $id): IntId => IntId::from($id), $categoryIds);
        $view->customFields = CustomFieldValueList::from($customFields);

        return $view;
    }

    private static function stringField(string $name, string $value): StringCustomFieldValue
    {
        return new StringCustomFieldValue(
            new ConfiguredFieldDefinition(
                new Uuid('11111111-2222-3333-4444-555555555555'),
                new CustomFieldDefinition(
                    shopwiredId: \abs(\crc32($name)) ?: 1,
                    name: $name,
                    type: CustomFieldType::Text,
                    label: null,
                    itemType: CustomFieldItemType::Product,
                    sortOrder: null,
                    allowedValues: null,
                ),
                null,
                null,
            ),
            $value,
        );
    }

    private static function dateField(string $name, DateTimeImmutable $value): DateTimeCustomFieldValue
    {
        return new DateTimeCustomFieldValue(
            new ConfiguredFieldDefinition(
                new Uuid('11111111-2222-3333-4444-555555555555'),
                new CustomFieldDefinition(
                    shopwiredId: \abs(\crc32($name)) ?: 1,
                    name: $name,
                    type: CustomFieldType::Date,
                    label: null,
                    itemType: CustomFieldItemType::Product,
                    sortOrder: null,
                    allowedValues: null,
                ),
                null,
                null,
            ),
            $value,
        );
    }
}
