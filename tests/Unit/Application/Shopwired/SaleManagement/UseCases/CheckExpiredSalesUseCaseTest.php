<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\SkippedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\CheckExpiredSalesUseCase;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\AbstractCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Catalog\Product\ValueObjects\Stock;
use App\Domain\Catalog\Product\ValueObjects\StockStatus;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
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
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(CheckExpiredSalesUseCase::class)]
#[Group('bypass-finals')]
final class CheckExpiredSalesUseCaseTest extends TestCase
{
    private ProductRepositoryInterface&MockInterface $productRepo;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepo;

    private UpdateProductSellingPricesUseCase&MockInterface $updatePricesUseCase;

    private LoggerInterface&MockInterface $logger;

    private CheckExpiredSalesUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class);
        $this->saleSettingsRepo->allows('findByProduct')->andReturnNull()->byDefault();
        $this->updatePricesUseCase = Mockery::mock(UpdateProductSellingPricesUseCase::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->useCase = new CheckExpiredSalesUseCase(
            productRepository: $this->productRepo,
            saleSettingsRepository: $this->saleSettingsRepo,
            updatePricesUseCase: $this->updatePricesUseCase,
            logger: $this->logger,
        );
    }

    #[Test]
    public function returns_zero_counts_when_no_products_on_sale(): void
    {
        $this->productRepo->shouldReceive('findProductViewsOnSale')->once()->andReturn([]);

        $result = $this->useCase->execute();

        self::assertSame(['checked' => 0, 'removed' => 0, 'failed' => 0], $result);
    }

    #[Test]
    public function removes_inactive_product(): void
    {
        $view = self::createView(id: 1, sku: 'SKU-001', isActive: false);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::on(static fn(array $commands): bool => \count($commands) === 1 && $commands[0]->sku->value === 'SKU-001'),
                Mockery::on(static fn(SaleSettings $s): bool => $s->removalReason === SaleRemovalReason::ProductInactive),
            )
            ->andReturn(self::acceptedUpdate());

        $result = $this->useCase->execute();

        self::assertSame(1, $result['checked']);
        self::assertSame(1, $result['removed']);
        self::assertSame(0, $result['failed']);
    }

    #[Test]
    public function removes_product_with_past_end_date(): void
    {
        $view = self::createView(id: 2, sku: 'SKU-002', customFields: [
            'sale_date_end' => '2026-03-01',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::type('array'),
                Mockery::on(static fn(SaleSettings $s): bool => $s->removalReason === SaleRemovalReason::EndDateReached),
            )
            ->andReturn(self::acceptedUpdate());

        $result = $this->useCase->execute();

        self::assertSame(1, $result['removed']);
    }

    #[Test]
    public function skips_product_with_future_end_date(): void
    {
        $view = self::createView(id: 3, sku: 'SKU-003', customFields: [
            'sale_date_end' => '2099-12-31',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(1, $result['checked']);
        self::assertSame(0, $result['removed']);
    }

    #[Test]
    public function keeps_the_sale_through_its_end_date(): void
    {
        $view = self::createView(id: 3, sku: 'SKU-003', customFields: [
            'sale_date_end' => new DateTimeImmutable('today', new DateTimeZone('Europe/London'))->format('Y-m-d'),
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(0, $result['removed']);
    }

    #[Test]
    public function counts_malformed_end_date_as_failed(): void
    {
        $view = self::createView(id: 4, sku: 'SKU-004', customFields: [
            'sale_date_end' => 'not-a-date',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 1], $result);
    }

    #[Test]
    public function removes_product_with_past_end_date_in_date_field(): void
    {
        $view = self::createView(id: 20, sku: 'SKU-020', customFields: [
            'sale_date_end' => new DateTimeImmutable('yesterday', new DateTimeZone('Europe/London')),
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::type('array'),
                Mockery::on(static fn(SaleSettings $s): bool => $s->removalReason === SaleRemovalReason::EndDateReached),
            )
            ->andReturn(self::acceptedUpdate());

        $result = $this->useCase->execute();

        self::assertSame(['checked' => 1, 'removed' => 1, 'failed' => 0], $result);
    }

    #[Test]
    public function keeps_product_with_future_end_date_in_date_field(): void
    {
        $view = self::createView(id: 21, sku: 'SKU-021', customFields: [
            'sale_date_end' => new DateTimeImmutable('tomorrow', new DateTimeZone('Europe/London')),
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 0], $result);
    }

    #[Test]
    public function keeps_the_sale_through_its_end_date_in_date_field(): void
    {
        $view = self::createView(id: 22, sku: 'SKU-022', customFields: [
            'sale_date_end' => new DateTimeImmutable('today', new DateTimeZone('Europe/London')),
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 0], $result);
    }

    #[Test]
    public function counts_non_date_sale_end_value_as_failed(): void
    {
        $view = self::createView(id: 23, sku: 'SKU-023', customFields: [
            'sale_date_end' => '2026',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');
        $this->logger->shouldReceive('warning')
            ->once()
            ->with(Mockery::type('string'), Mockery::on(static fn(array $context): bool => $context['product_id'] === 23));

        $result = $this->useCase->execute();

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 1], $result);
    }

    #[Test]
    public function counts_pre_2000_sale_end_date_as_failed(): void
    {
        $view = self::createView(id: 24, sku: 'SKU-024', customFields: [
            'sale_date_end' => 2026,
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');
        $this->logger->shouldReceive('warning')
            ->once()
            ->with(Mockery::type('string'), Mockery::on(static fn(array $context): bool => $context['product_id'] === 24));

        $result = $this->useCase->execute();

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 1], $result);
    }

    #[Test]
    public function applies_the_stock_threshold_when_the_end_date_is_unreadable(): void
    {
        $view = self::createView(id: 26, sku: 'SKU-026', availableStock: 2, customFields: [
            'sale_date_end' => 2026,
            'sale_ends_stock' => '3',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::type('array'),
                Mockery::on(static fn(SaleSettings $s): bool => $s->removalReason === SaleRemovalReason::SaleUnitsSold),
            )
            ->andReturn(self::acceptedUpdate());

        $result = $this->useCase->execute();

        self::assertSame(['checked' => 1, 'removed' => 1, 'failed' => 0], $result);
    }

    #[Test]
    public function removes_inactive_product_with_unreadable_end_date(): void
    {
        $view = self::createView(id: 25, sku: 'SKU-025', isActive: false, customFields: [
            'sale_date_end' => 2026,
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::type('array'),
                Mockery::on(static fn(SaleSettings $s): bool => $s->removalReason === SaleRemovalReason::ProductInactive),
            )
            ->andReturn(self::acceptedUpdate());

        $result = $this->useCase->execute();

        self::assertSame(['checked' => 1, 'removed' => 1, 'failed' => 0], $result);
    }

    #[Test]
    public function skips_product_with_no_end_date(): void
    {
        $view = self::createView(id: 5, sku: 'SKU-005');
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(0, $result['removed']);
    }

    #[Test]
    public function removes_out_of_stock_discontinued_product(): void
    {
        $view = self::createView(id: 6, sku: 'SKU-006', availableStock: 0, customFields: [
            'discontinued' => 'yes',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::type('array'),
                Mockery::on(static fn(SaleSettings $s): bool => $s->removalReason === SaleRemovalReason::OutOfStockDiscontinued),
            )
            ->andReturn(self::acceptedUpdate());

        $result = $this->useCase->execute();

        self::assertSame(1, $result['removed']);
    }

    #[Test]
    public function skips_in_stock_discontinued_product(): void
    {
        $view = self::createView(id: 7, sku: 'SKU-007', availableStock: 10, customFields: [
            'discontinued' => 'yes',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(0, $result['removed']);
    }

    #[Test]
    public function skips_out_of_stock_not_discontinued_product(): void
    {
        $view = self::createView(id: 8, sku: 'SKU-008', availableStock: 0);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(0, $result['removed']);
    }

    #[Test]
    public function keeps_the_sale_of_an_out_of_stock_product_with_a_blank_discontinued_field(): void
    {
        $this->productOnSale(['discontinued' => ''], availableStock: 0);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 0], $this->useCase->execute());
    }

    #[Test]
    public function removes_product_when_stock_at_threshold(): void
    {
        $view = self::createView(id: 9, sku: 'SKU-009', availableStock: 5, customFields: [
            'sale_ends_stock' => '5',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::type('array'),
                Mockery::on(static fn(SaleSettings $s): bool => $s->removalReason === SaleRemovalReason::SaleUnitsSold),
            )
            ->andReturn(self::acceptedUpdate());

        $result = $this->useCase->execute();

        self::assertSame(1, $result['removed']);
    }

    #[Test]
    public function removes_product_when_stock_below_threshold(): void
    {
        $view = self::createView(id: 10, sku: 'SKU-010', availableStock: 2, customFields: [
            'sale_ends_stock' => '5',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);

        $this->updatePricesUseCase->shouldReceive('execute')->once()->andReturn(self::acceptedUpdate());

        $result = $this->useCase->execute();

        self::assertSame(1, $result['removed']);
    }

    #[Test]
    public function skips_product_when_stock_above_threshold(): void
    {
        $view = self::createView(id: 11, sku: 'SKU-011', availableStock: 10, customFields: [
            'sale_ends_stock' => '5',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(0, $result['removed']);
    }

    #[Test]
    public function skips_product_with_non_numeric_threshold(): void
    {
        $view = self::createView(id: 12, sku: 'SKU-012', availableStock: 2, customFields: [
            'sale_ends_stock' => 'abc',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(0, $result['removed']);
    }

    #[Test]
    public function skips_product_with_empty_threshold(): void
    {
        $view = self::createView(id: 13, sku: 'SKU-013', availableStock: 2, customFields: [
            'sale_ends_stock' => '',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $result = $this->useCase->execute();

        self::assertSame(0, $result['removed']);
    }

    #[Test]
    public function increments_failed_count_when_product_has_no_sku(): void
    {
        $view = self::createView(id: 14, sku: null, isActive: false);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldNotReceive('execute');

        $this->logger->shouldReceive('warning')
            ->once()
            ->with('Cannot auto-remove sale: product has no on-sale SKUs', Mockery::on(
                static fn(array $ctx): bool => $ctx['product_id'] === 14 && $ctx['reason'] === 'product_inactive',
            ));

        $result = $this->useCase->execute();

        self::assertSame(1, $result['checked']);
        self::assertSame(0, $result['removed']);
        self::assertSame(1, $result['failed']);
    }

    #[Test]
    public function continues_processing_when_individual_removal_fails(): void
    {
        $failing = self::createView(id: 16, sku: 'FAIL-001', isActive: false);
        $succeeding = self::createView(id: 17, sku: 'OK-001', isActive: false);

        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$failing, $succeeding]);

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::on(static fn(array $c): bool => $c[0]->sku->value === 'FAIL-001'),
                Mockery::type(SaleSettings::class),
            )
            ->andThrow(new ExternalServiceUnavailableException('ShopWired'));

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::on(static fn(array $c): bool => $c[0]->sku->value === 'OK-001'),
                Mockery::type(SaleSettings::class),
            )
            ->andReturn(self::acceptedUpdate());

        $this->logger->shouldReceive('error')
            ->once()
            ->with('Failed to auto-remove product from sale', Mockery::on(
                static fn(array $ctx): bool => $ctx['product_id'] === 16 && $ctx['skus'] === ['FAIL-001'],
            ));

        $result = $this->useCase->execute();

        self::assertSame(2, $result['checked']);
        self::assertSame(1, $result['removed']);
        self::assertSame(1, $result['failed']);
    }

    #[Test]
    public function inactive_takes_priority_over_end_date(): void
    {
        $view = self::createView(id: 18, sku: 'SKU-018', isActive: false, customFields: [
            'sale_date_end' => '2026-01-01',
        ]);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);

        $this->updatePricesUseCase->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::type('array'),
                Mockery::on(static fn(SaleSettings $s): bool => $s->removalReason === SaleRemovalReason::ProductInactive),
            )
            ->andReturn(self::acceptedUpdate());

        $result = $this->useCase->execute();

        self::assertSame(1, $result['removed']);
    }

    #[Test]
    public function counts_a_skipped_removal_as_failed(): void
    {
        $view = self::createView(id: 19, sku: 'SKU-019', isActive: false);
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldReceive('execute')->once()->andReturn(new PriceUpdateResult(
            total: 1,
            skipped: [new SkippedPriceUpdateResult(Sku::fromTrusted('SKU-019'), 'Prices unchanged')],
        ));

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 1], $this->useCase->execute());
    }

    #[Test]
    public function counts_a_partly_refused_removal_as_failed(): void
    {
        $view = self::createView(id: 20, sku: 'SKU-020', isActive: false, variationSku: 'SKU-020-A');
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldReceive('execute')->once()->andReturn(new PriceUpdateResult(
            total: 2,
            succeededSkus: [Sku::fromTrusted('SKU-020')],
            permanentFailures: [new FailedPriceUpdateResult(Sku::fromTrusted('SKU-020-A'), 'SKU not updated')],
        ));

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 1], $this->useCase->execute());
    }

    #[Test]
    public function logs_the_skus_that_stay_on_sale(): void
    {
        $view = self::createView(id: 21, sku: 'SKU-021', isActive: false, variationSku: 'SKU-021-A');
        $this->productRepo->shouldReceive('findProductViewsOnSale')->andReturn([$view]);
        $this->updatePricesUseCase->shouldReceive('execute')->once()->andReturn(new PriceUpdateResult(
            total: 2,
            skipped: [new SkippedPriceUpdateResult(Sku::fromTrusted('SKU-021'), 'Prices unchanged')],
            permanentFailures: [new FailedPriceUpdateResult(Sku::fromTrusted('SKU-021-A'), 'SKU not updated')],
            temporaryFailures: [new FailedPriceUpdateResult(null, 'ShopWired timed out')],
        ));

        $this->logger->shouldReceive('error')
            ->once()
            ->with('Sale removal not confirmed for every SKU', [
                'product_id' => 21,
                'skus' => ['SKU-021', 'SKU-021-A'],
                'reason' => 'product_inactive',
                'not_removed' => [
                    ['sku' => 'SKU-021', 'reason' => 'Prices unchanged'],
                    ['sku' => 'SKU-021-A', 'reason' => 'SKU not updated'],
                    ['sku' => null, 'reason' => 'ShopWired timed out'],
                ],
            ]);
        $this->logger->shouldNotReceive('info')->with('Auto-removed product from sale', Mockery::any());

        $this->useCase->execute();
    }

    #[Test]
    public function keeps_a_sale_whose_saved_end_date_is_later_than_the_copied_one(): void
    {
        $this->productOnSale(['sale_date_end' => '2026-03-01']);
        $this->savedSettings(new SaleSettings('Clearance', saleEndDate: new DateTimeImmutable('2099-12-31')));
        $this->updatePricesUseCase->shouldNotReceive('execute');

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 0], $this->useCase->execute());
    }

    #[Test]
    public function ends_a_sale_whose_saved_end_date_has_passed_before_it_was_copied(): void
    {
        $this->productOnSale(['sale_date_end' => '2099-12-31']);
        $this->savedSettings(new SaleSettings('Clearance', saleEndDate: new DateTimeImmutable('2026-03-01')));
        $this->expectSalePriceCleared(SaleRemovalReason::EndDateReached);

        self::assertSame(['checked' => 1, 'removed' => 1, 'failed' => 0], $this->useCase->execute());
    }

    #[Test]
    public function uses_the_copied_end_date_when_no_settings_are_saved(): void
    {
        $this->productOnSale(['sale_date_end' => '2026-03-01']);
        $this->expectSalePriceCleared(SaleRemovalReason::EndDateReached);

        self::assertSame(['checked' => 1, 'removed' => 1, 'failed' => 0], $this->useCase->execute());
    }

    #[Test]
    public function keeps_a_sale_whose_saved_stock_limit_is_not_reached(): void
    {
        $this->productOnSale(['sale_ends_stock' => '10'], availableStock: 8);
        $this->savedSettings(new SaleSettings('Clearance', saleEndsStock: 5));
        $this->updatePricesUseCase->shouldNotReceive('execute');

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 0], $this->useCase->execute());
    }

    #[Test]
    public function ends_a_sale_whose_saved_stock_limit_is_reached_before_it_was_copied(): void
    {
        $this->productOnSale(['sale_ends_stock' => '5'], availableStock: 10);
        $this->savedSettings(new SaleSettings('Clearance', saleEndsStock: 10));
        $this->expectSalePriceCleared(SaleRemovalReason::SaleUnitsSold);

        self::assertSame(['checked' => 1, 'removed' => 1, 'failed' => 0], $this->useCase->execute());
    }

    #[Test]
    public function saved_settings_with_no_end_date_or_stock_limit_keep_the_sale_running(): void
    {
        $this->productOnSale(['sale_date_end' => '2026-03-01', 'sale_ends_stock' => '10'], availableStock: 8);
        $this->savedSettings(new SaleSettings('Clearance'));
        $this->updatePricesUseCase->shouldNotReceive('execute');

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 0], $this->useCase->execute());
    }

    #[Test]
    public function keeps_the_sale_through_its_saved_end_date(): void
    {
        $this->productOnSale([]);
        $today = new DateTimeImmutable('now', new DateTimeZone('Europe/London'))->format('Y-m-d');
        $this->savedSettings(new SaleSettings('Clearance', saleEndDate: new DateTimeImmutable($today, new DateTimeZone('UTC'))));
        $this->updatePricesUseCase->shouldNotReceive('execute');

        self::assertSame(['checked' => 1, 'removed' => 0, 'failed' => 0], $this->useCase->execute());
    }

    /**
     * @param array<string, string|int|DateTimeImmutable> $customFields
     */
    private function productOnSale(array $customFields, int $availableStock = 100): void
    {
        $view = self::createView(id: 30, sku: 'SKU-030', availableStock: $availableStock, customFields: $customFields);
        $this->productRepo->expects('findProductViewsOnSale')->andReturn([$view]);
    }

    private function savedSettings(SaleSettings $settings): void
    {
        $this->saleSettingsRepo->expects('findByProduct')
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === 30))
            ->andReturn($settings);
    }

    private function expectSalePriceCleared(SaleRemovalReason $reason): void
    {
        $this->updatePricesUseCase->expects('execute')->with(
            Mockery::on(static fn(array $commands): bool => \count($commands) === 1 && $commands[0]->sku->value === 'SKU-030' && $commands[0]->clearsSalePrice()),
            Mockery::on(static fn(SaleSettings $settings): bool => $settings->removalReason === $reason),
        )->andReturn(self::acceptedUpdate());
    }

    private static function acceptedUpdate(): PriceUpdateResult
    {
        return new PriceUpdateResult(total: 1, succeededSkus: [Sku::fromTrusted('SKU')]);
    }

    /**
     * @param array<string, string|int|DateTimeImmutable> $customFields text value, date-field timestamp, or date-field date
     */
    private static function createView(
        int $id,
        ?string $sku,
        bool $isActive = true,
        int $availableStock = 100,
        array $customFields = [],
        ?string $variationSku = null,
    ): ProductView&MockInterface {
        $typedFields = self::buildTypedCustomFields($customFields);
        $onSaleSkus = \array_map(Sku::fromTrusted(...), \array_values(\array_filter([$sku, $variationSku])));

        $view = Mockery::mock(ProductView::class);
        $view->id = IntId::from($id);
        $view->isActive = $isActive;
        $view->customFields = CustomFieldValueList::from($typedFields);
        $view->stockLevel = new Stock(availableStock: $availableStock, physicalStock: $availableStock);
        $view->stockStatus = new StockStatus(
            discontinued: $view->customFields->stringByName('discontinued'),
            preorderDate: null,
            otherStockStatus: null,
        );

        $view->shouldReceive('getCustomField')
            ->andReturnUsing(static fn(string $name): ?AbstractCustomFieldValue => \array_find(
                $typedFields,
                static fn(AbstractCustomFieldValue $field): bool => $field->name() === $name,
            ));

        $view->shouldReceive('allOnSaleSkus')->andReturn($onSaleSkus);

        return $view;
    }

    /**
     * @param array<string, string|int|DateTimeImmutable> $rawFields
     *
     * @return list<AbstractCustomFieldValue>
     */
    private static function buildTypedCustomFields(array $rawFields): array
    {
        $typed = [];
        $id = 0;

        foreach ($rawFields as $name => $value) {
            $type = \is_string($value) ? CustomFieldType::Text : CustomFieldType::Date;
            $definition = new ConfiguredFieldDefinition(
                new Uuid('11111111-2222-3333-4444-555555555555'),
                new CustomFieldDefinition(
                    shopwiredId: ++$id,
                    name: $name,
                    type: $type,
                    label: $name,
                    itemType: CustomFieldItemType::Product,
                    sortOrder: null,
                    allowedValues: null,
                ),
                null,
                null,
            );

            $typed[] = match (true) {
                \is_string($value) => new StringCustomFieldValue(definition: $definition, value: $value),
                \is_int($value) => DateTimeCustomFieldValue::fromTimestamp($definition, $value),
                default => new DateTimeCustomFieldValue($definition, $value),
            };
        }

        return $typed;
    }
}
