<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\Resolvers\ProductSaleStateResolver;
use App\Application\Shopwired\SaleManagement\Results\ProductSaleStateResult;
use App\Application\Shopwired\SaleManagement\UseCases\ReconcileProductSaleStateUseCase;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\AbstractCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ReconcileProductSaleStateUseCase::class)]
#[Group('bypass-finals')]
final class ReconcileProductSaleStateUseCaseTest extends TestCase
{
    private const int SALE_CATEGORY_ID = 999;

    private ProductRepositoryInterface&MockInterface $productRepo;

    private SaleReconciliationDispatcherInterface&MockInterface $dispatcher;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepo;

    private ProductSaleStateResolver&MockInterface $specification;

    private LoggerInterface&MockInterface $logger;

    private ReconcileProductSaleStateUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->dispatcher = Mockery::mock(SaleReconciliationDispatcherInterface::class);
        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class);
        $this->specification = Mockery::mock(ProductSaleStateResolver::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->useCase = new ReconcileProductSaleStateUseCase(
            productRepo: $this->productRepo,
            dispatcher: $this->dispatcher,
            saleSettingsRepo: $this->saleSettingsRepo,
            specification: $this->specification,
            logger: $this->logger,
            saleCategoryId: self::SALE_CATEGORY_ID,
        );
    }

    #[Test]
    public function returns_early_when_no_drift_detected(): void
    {
        $productId = IntId::from(42);

        $this->productRepo->shouldReceive('hasSaleStateDrift')
            ->once()
            ->with(
                Mockery::on(static fn(IntId $id): bool => $id->value === 42),
                self::SALE_CATEGORY_ID,
            )
            ->andReturnFalse();

        $this->productRepo->shouldNotReceive('findDetailedProductView');
        $this->dispatcher->shouldNotReceive('dispatchAddToSale');
        $this->dispatcher->shouldNotReceive('dispatchRemoveFromSale');
        $this->saleSettingsRepo->shouldNotReceive('findByProduct');

        $this->useCase->execute($productId);
    }

    #[Test]
    public function dispatches_add_to_sale_when_drift_needs_add_and_settings_in_db(): void
    {
        $productId = IntId::from(10);
        $view = self::createView();
        $dbSettings = new SaleSettings(saleReason: 'Flash Sale');

        $result = new ProductSaleStateResult(
            productId: $productId,
            shouldBeOnSale: true,
            needsAddToSale: true,
            needsRemoveFromSale: false,
        );

        $this->productRepo->shouldReceive('hasSaleStateDrift')->once()->andReturnTrue();
        $this->productRepo->shouldReceive('findDetailedProductView')
            ->once()
            ->with(
                Mockery::on(static fn(IntId $id): bool => $id->value === 10),
                [ProductInclude::CustomFields],
            )
            ->andReturn($view);

        $this->specification->shouldReceive('evaluate')
            ->once()
            ->with($view)
            ->andReturn($result);

        $this->saleSettingsRepo->shouldReceive('findByProduct')
            ->once()
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === 10))
            ->andReturn($dbSettings);
        $this->saleSettingsRepo->shouldNotReceive('save');

        $this->dispatcher->shouldReceive('dispatchAddToSale')
            ->once()
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === 10));

        $this->dispatcher->shouldNotReceive('dispatchRemoveFromSale');

        $this->useCase->execute($productId);
    }

    #[Test]
    public function dispatches_remove_from_sale_and_sku_updates_when_drift_needs_remove(): void
    {
        $productId = IntId::from(20);
        $view = self::createView();

        $result = new ProductSaleStateResult(
            productId: $productId,
            shouldBeOnSale: false,
            needsAddToSale: false,
            needsRemoveFromSale: true,
        );

        $this->productRepo->shouldReceive('hasSaleStateDrift')->once()->andReturnTrue();
        $this->productRepo->shouldReceive('findDetailedProductView')
            ->once()
            ->with(
                Mockery::on(static fn(IntId $id): bool => $id->value === 20),
                [ProductInclude::CustomFields],
            )
            ->andReturn($view);

        $this->specification->shouldReceive('evaluate')
            ->once()
            ->with($view)
            ->andReturn($result);

        $this->dispatcher->shouldNotReceive('dispatchAddToSale');
        $this->saleSettingsRepo->shouldNotReceive('findByProduct');

        $this->dispatcher->shouldReceive('dispatchRemoveFromSale')
            ->once()
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === 20));

        $this->useCase->execute($productId);
    }

    #[Test]
    public function does_not_dispatch_when_specification_says_no_correction_needed(): void
    {
        $productId = IntId::from(30);
        $view = self::createView();

        $result = new ProductSaleStateResult(
            productId: $productId,
            shouldBeOnSale: true,
            needsAddToSale: false,
            needsRemoveFromSale: false,
        );

        $this->productRepo->shouldReceive('hasSaleStateDrift')->once()->andReturnTrue();
        $this->productRepo->shouldReceive('findDetailedProductView')->once()->andReturn($view);
        $this->specification->shouldReceive('evaluate')->once()->andReturn($result);

        $this->dispatcher->shouldNotReceive('dispatchAddToSale');
        $this->dispatcher->shouldNotReceive('dispatchRemoveFromSale');
        $this->saleSettingsRepo->shouldNotReceive('findByProduct');

        $this->useCase->execute($productId);
    }

    #[Test]
    public function reconstructs_and_persists_sale_settings_from_custom_fields_when_no_db_row(): void
    {
        $productId = IntId::from(40);
        $view = self::createView(customFields: [
            self::stringField('sale_reason', 'Clearance'),
            self::stringField('sale_comments', 'End of line'),
            self::dateField('sale_date_end', new DateTimeImmutable('2099-12-31')),
            self::stringField('sale_ends_stock', '10'),
        ]);

        $result = new ProductSaleStateResult(
            productId: $productId,
            shouldBeOnSale: true,
            needsAddToSale: true,
            needsRemoveFromSale: false,
        );

        $this->productRepo->shouldReceive('hasSaleStateDrift')->once()->andReturnTrue();
        $this->productRepo->shouldReceive('findDetailedProductView')->once()->andReturn($view);
        $this->specification->shouldReceive('evaluate')->once()->andReturn($result);

        $this->saleSettingsRepo->shouldReceive('findByProduct')
            ->once()
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === 40))
            ->andReturnNull();

        $this->saleSettingsRepo->shouldReceive('save')
            ->once()
            ->with(
                Mockery::on(static fn(IntId $id): bool => $id->value === 40),
                Mockery::on(static fn(SaleSettings $s): bool => $s->saleReason === 'Clearance'
                    && $s->saleComments === 'End of line'
                    && $s->saleEndDate instanceof DateTimeImmutable
                    && $s->saleEndDate->format('Y-m-d') === '2099-12-31'
                    && $s->saleEndsStock === 10),
            );

        $this->dispatcher->shouldReceive('dispatchAddToSale')
            ->once()
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === 40));

        $this->useCase->execute($productId);
    }

    #[Test]
    public function uses_fallback_reconciliation_reason_when_no_db_row_and_no_custom_fields(): void
    {
        $productId = IntId::from(50);
        $view = self::createView(customFields: []);

        $result = new ProductSaleStateResult(
            productId: $productId,
            shouldBeOnSale: true,
            needsAddToSale: true,
            needsRemoveFromSale: false,
        );

        $this->productRepo->shouldReceive('hasSaleStateDrift')->once()->andReturnTrue();
        $this->productRepo->shouldReceive('findDetailedProductView')->once()->andReturn($view);
        $this->specification->shouldReceive('evaluate')->once()->andReturn($result);

        $this->saleSettingsRepo->shouldReceive('findByProduct')
            ->once()
            ->andReturnNull();

        $this->saleSettingsRepo->shouldReceive('save')
            ->once()
            ->with(
                Mockery::any(),
                Mockery::on(static fn(SaleSettings $s): bool => $s->saleReason === 'Reconciliation'
                    && $s->saleComments === null
                    && $s->saleEndDate === null
                    && $s->saleEndsStock === null),
            );

        $this->dispatcher->shouldReceive('dispatchAddToSale')
            ->once()
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === 50));

        $this->useCase->execute($productId);
    }

    #[Test]
    public function fallback_reason_keeps_the_stored_sale_start_date(): void
    {
        $productId = IntId::from(51);
        $view = self::createView(customFields: [self::dateField('sale_date_start', new DateTimeImmutable('2026-03-23'))]);

        $this->productRepo->shouldReceive('hasSaleStateDrift')->once()->andReturnTrue();
        $this->productRepo->shouldReceive('findDetailedProductView')->once()->andReturn($view);
        $this->specification->shouldReceive('evaluate')->once()->andReturn(new ProductSaleStateResult(
            productId: $productId,
            shouldBeOnSale: true,
            needsAddToSale: true,
            needsRemoveFromSale: false,
        ));
        $this->saleSettingsRepo->shouldReceive('findByProduct')->once()->andReturnNull();
        $this->saleSettingsRepo->shouldReceive('save')
            ->once()
            ->with(
                Mockery::any(),
                Mockery::on(static fn(SaleSettings $s): bool => $s->saleReason === 'Reconciliation'
                    && $s->saleStartDate?->format('Y-m-d') === '2026-03-23'),
            );
        $this->dispatcher->shouldReceive('dispatchAddToSale')->once();

        $this->useCase->execute($productId);
    }

    /**
     * @param list<AbstractCustomFieldValue> $customFields
     */
    private static function createView(array $customFields = []): ProductView&MockInterface
    {
        $view = Mockery::mock(ProductView::class);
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
