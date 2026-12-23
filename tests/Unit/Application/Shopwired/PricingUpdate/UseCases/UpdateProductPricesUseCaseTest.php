<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\PricingUpdate\UseCases;

use App\Application\Catalog\RetailPricing\UseCases\UpdateProductRetailPricesUseCase;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\Results\FailedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\Results\SkippedPriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\SaleStatePersistenceService;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductPricesUseCase;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Commands\UpdateRetailPriceCommand;
use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(UpdateProductPricesUseCase::class)]
#[Group('bypass-finals')]
final class UpdateProductPricesUseCaseTest extends TestCase
{
    private const int PRODUCT_ID = 501;

    private UpdateProductSellingPricesUseCase&MockInterface $sellingPrices;

    private UpdateProductRetailPricesUseCase&MockInterface $retailPrices;

    private ProductRepositoryInterface&MockInterface $productRepo;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepo;

    private SaleReconciliationDispatcherInterface&MockInterface $saleReconciliationDispatcher;

    private LoggerInterface&MockInterface $logger;

    private UpdateProductPricesUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sellingPrices = Mockery::mock(UpdateProductSellingPricesUseCase::class);
        $this->retailPrices = Mockery::mock(UpdateProductRetailPricesUseCase::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class);
        $this->saleReconciliationDispatcher = Mockery::mock(SaleReconciliationDispatcherInterface::class);

        $this->useCase = new UpdateProductPricesUseCase(
            $this->sellingPrices,
            $this->retailPrices,
            $this->productRepo,
            new SaleStatePersistenceService($this->saleSettingsRepo, $this->saleReconciliationDispatcher, $this->logger),
            $this->logger,
        );
    }

    #[Test]
    public function routes_selling_and_rrp_changes_to_their_own_use_case_and_merges_the_results(): void
    {
        $priceOnly = new UpdatePriceCommand(Sku::fromTrusted('PRICE-ONLY'), price: Money::inclusive(30.00));
        $saleOnly = new UpdatePriceCommand(Sku::fromTrusted('SALE-ONLY'), salePrice: Money::inclusive(25.00));
        $rrpOnly = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));
        $priceAndRrp = new UpdatePriceCommand(
            Sku::fromTrusted('BOTH'),
            price: Money::inclusive(50.00),
            rrp: Money::inclusive(60.00),
        );
        $saleSettings = new SaleSettings(saleReason: 'Clearance');
        $failure = new FailedPriceUpdateResult(Sku::fromTrusted('SALE-ONLY'), 'rejected');

        $this->sellingPrices->expects('execute')
            ->with([$priceOnly, $saleOnly, $priceAndRrp], $saleSettings)
            ->andReturn(new PriceUpdateResult(
                total: 3,
                succeededSkus: [$priceOnly->sku, $priceAndRrp->sku],
                permanentFailures: [$failure],
            ));
        $this->retailPrices->expects('execute')
            ->with(
                Mockery::on(static fn(IntId $id): bool => $id->value === self::PRODUCT_ID),
                Mockery::on(static fn(array $commands): bool => self::rrpPairs($commands) === [
                    ['RRP-ONLY', 40.00],
                    ['BOTH', 60.00],
                ]),
            )
            ->andReturn(new PriceUpdateResult(total: 2, succeededSkus: [$rrpOnly->sku, $priceAndRrp->sku]));

        $result = $this->useCase->execute(
            IntId::from(self::PRODUCT_ID),
            [$priceOnly, $saleOnly, $rrpOnly, $priceAndRrp],
            $saleSettings,
        );

        self::assertSame(4, $result->total);
        self::assertSame(3, $result->succeeded);
        self::assertSame([$failure], $result->permanentFailures);
        self::assertSame([], $result->temporaryFailures);
    }

    #[Test]
    public function rrp_only_updates_never_reach_the_selling_price_use_case(): void
    {
        $command = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));

        $this->sellingPrices->shouldNotReceive('execute');
        $this->retailPrices->expects('execute')->andReturn(new PriceUpdateResult(total: 1, succeededSkus: [$command->sku]));

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$command]);

        self::assertSame(1, $result->total);
        self::assertSame(1, $result->succeeded);
        self::assertTrue($result->allSucceeded());
    }

    #[Test]
    public function selling_only_updates_never_reach_the_retail_price_use_case(): void
    {
        $command = new UpdatePriceCommand(Sku::fromTrusted('PRICE-ONLY'), price: Money::inclusive(30.00));

        $this->sellingPrices->expects('execute')->with([$command], null)
            ->andReturn(new PriceUpdateResult(total: 1, succeededSkus: [$command->sku]));
        $this->retailPrices->shouldNotReceive('execute');

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$command]);

        self::assertSame(1, $result->total);
        self::assertSame(1, $result->succeeded);
    }

    #[Test]
    public function an_empty_update_calls_neither_use_case_and_reports_nothing_done(): void
    {
        $this->sellingPrices->shouldNotReceive('execute');
        $this->retailPrices->shouldNotReceive('execute');

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), []);

        self::assertSame(0, $result->total);
        self::assertSame(0, $result->succeeded);
        self::assertFalse($result->hasFailures());
    }

    #[Test]
    public function a_failed_rrp_upsert_marks_every_rrp_sku_failed_even_when_its_price_saved(): void
    {
        $priceAndRrp = new UpdatePriceCommand(
            Sku::fromTrusted('BOTH'),
            price: Money::inclusive(50.00),
            rrp: Money::inclusive(60.00),
        );
        $rrpOnly = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));
        $exception = new DatabaseOperationFailedException('upsert retail prices', 'connection lost');

        $this->sellingPrices->expects('execute')->andReturn(new PriceUpdateResult(total: 1, succeededSkus: [$priceAndRrp->sku]));
        $this->retailPrices->expects('execute')->andThrow($exception);
        $this->logger->expects('error')->with('Retail price bulk upsert failed', [
            'product_id' => self::PRODUCT_ID,
            'rrp_commands' => 2,
            'exception' => $exception->getMessage(),
        ]);

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$priceAndRrp, $rrpOnly]);

        self::assertSame(2, $result->total);
        self::assertSame(0, $result->succeeded);
        self::assertSame(
            [['BOTH', $exception->getMessage()], ['RRP-ONLY', $exception->getMessage()]],
            \array_map(
                static fn(FailedPriceUpdateResult $failure): array => [$failure->sku?->value, $failure->error],
                $result->permanentFailures,
            ),
        );
    }

    #[Test]
    public function an_unavailable_retail_store_is_reported_as_failures_not_thrown(): void
    {
        $rrpOnly = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));

        $this->sellingPrices->shouldNotReceive('execute');
        $this->retailPrices->expects('execute')->andThrow(new DatabaseUnavailableException());

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$rrpOnly]);

        self::assertSame(1, $result->total);
        self::assertSame(0, $result->succeeded);
        self::assertCount(1, $result->permanentFailures);
        self::assertSame('RRP-ONLY', $result->permanentFailures[0]->sku?->value);
    }

    #[Test]
    public function a_row_whose_price_failed_is_not_counted_as_succeeded_because_its_rrp_saved(): void
    {
        $priceAndRrp = new UpdatePriceCommand(
            Sku::fromTrusted('BOTH'),
            price: Money::inclusive(50.00),
            rrp: Money::inclusive(60.00),
        );
        $failureNamingNoSku = new FailedPriceUpdateResult(sku: null, error: 'ShopWired timed out');

        $this->sellingPrices->expects('execute')->andReturn(new PriceUpdateResult(total: 1, temporaryFailures: [$failureNamingNoSku]));
        $this->retailPrices->expects('execute')->andReturn(new PriceUpdateResult(total: 1, succeededSkus: [$priceAndRrp->sku]));

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$priceAndRrp]);

        self::assertSame(1, $result->total);
        self::assertSame(0, $result->succeeded);
        self::assertSame([$failureNamingNoSku], $result->temporaryFailures);
    }

    #[Test]
    public function a_row_whose_price_was_already_right_succeeds_when_its_rrp_saves(): void
    {
        $priceAndRrp = new UpdatePriceCommand(
            Sku::fromTrusted('BOTH'),
            price: Money::inclusive(50.00),
            rrp: Money::inclusive(60.00),
        );

        $this->sellingPrices->expects('execute')->andReturn(
            new PriceUpdateResult(total: 1, skipped: [new SkippedPriceUpdateResult($priceAndRrp->sku, 'unchanged')]),
        );
        $this->retailPrices->expects('execute')->andReturn(new PriceUpdateResult(total: 1, succeededSkus: [$priceAndRrp->sku]));

        self::assertSame(1, $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$priceAndRrp])->succeeded);
    }

    #[Test]
    public function sale_settings_sent_with_only_an_rrp_change_are_stored(): void
    {
        $command = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));
        $saleSettings = new SaleSettings(saleReason: 'Clearance', saleEndDate: new DateTimeImmutable('2026-12-31'));

        $this->expectSettingsStoredAndCopied($saleSettings);
        $this->retailPrices->expects('execute')->andReturn(new PriceUpdateResult(total: 1, succeededSkus: [$command->sku]));

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$command], $saleSettings);

        self::assertTrue($result->allSucceeded());
    }

    #[Test]
    public function sale_settings_without_sku_updates_are_stored(): void
    {
        $saleSettings = new SaleSettings(saleReason: 'Clearance', saleEndsStock: 3);

        $this->expectSettingsStoredAndCopied($saleSettings);

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [], $saleSettings);

        self::assertSame(0, $result->total);
        self::assertTrue($result->allSucceeded());
    }

    #[Test]
    public function sale_settings_for_a_product_not_on_sale_are_reported_as_not_saved(): void
    {
        $this->productRepo->expects('getProduct')->andReturn(self::product(salePrice: null));
        $this->saleSettingsRepo->shouldNotReceive('save');
        $this->saleReconciliationDispatcher->shouldNotReceive('dispatchNow');

        $result = $this->useCase->execute(IntId::from(self::PRODUCT_ID), [], new SaleSettings(saleReason: 'Clearance'));

        self::assertSame(['Sale settings not saved: the product is not on sale'], \array_column($result->permanentFailures, 'error'));
    }

    #[Test]
    public function sale_settings_for_an_unknown_product_are_refused(): void
    {
        $this->productRepo->expects('getProduct')->andThrow(new RecordNotFoundException('Product', self::PRODUCT_ID));
        $this->saleSettingsRepo->shouldNotReceive('save');
        $this->expectException(RecordNotFoundException::class);

        $this->useCase->execute(IntId::from(self::PRODUCT_ID), [], new SaleSettings(saleReason: 'Clearance'));
    }

    #[Test]
    public function removal_settings_sent_with_only_an_rrp_change_do_not_overwrite_the_running_sale(): void
    {
        $command = new UpdatePriceCommand(Sku::fromTrusted('RRP-ONLY'), rrp: Money::inclusive(40.00));
        $this->productRepo->allows('getProduct')->andReturn(self::product());
        $this->retailPrices->expects('execute')->andReturn(new PriceUpdateResult(total: 1, succeededSkus: [$command->sku]));
        $this->saleSettingsRepo->shouldNotReceive('save');
        $this->saleReconciliationDispatcher->shouldNotReceive('dispatchNow');

        $this->useCase->execute(IntId::from(self::PRODUCT_ID), [$command], SaleSettings::forRemoval(SaleRemovalReason::Manual));
    }

    private function expectSettingsStoredAndCopied(SaleSettings $saleSettings): void
    {
        $isProduct = static fn(IntId $id): bool => $id->value === self::PRODUCT_ID;

        $this->productRepo->expects('getProduct')->with(Mockery::on($isProduct))->andReturn(self::product());
        $this->saleSettingsRepo->expects('save')->with(Mockery::on($isProduct), $saleSettings);
        $this->saleReconciliationDispatcher->expects('dispatchNow')->with(Mockery::on($isProduct));
    }

    private static function product(?float $salePrice = 15.00): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: 'MASTER-001',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: 20.00,
            costPrice: null,
            salePrice: $salePrice,
            comparePrice: null,
            stock: 100,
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

    /**
     * @param array<array-key, mixed> $commands
     *
     * @return list<array{string, float}>
     */
    private static function rrpPairs(array $commands): array
    {
        return \array_values(\array_map(
            static fn(UpdateRetailPriceCommand $command): array => [$command->sku->value, $command->rrp->toGross()],
            $commands,
        ));
    }
}
