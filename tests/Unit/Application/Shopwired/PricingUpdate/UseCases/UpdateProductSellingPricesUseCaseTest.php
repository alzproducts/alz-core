<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Shopwired\PricingUpdate\UseCases;

use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateClientResult;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateResult;
use App\Application\Shopwired\PricingUpdate\SaleStatePersistenceService;
use App\Application\Shopwired\PricingUpdate\UseCases\UpdateProductSellingPricesUseCase;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use App\Domain\Catalog\Product\Events\ProductPricingUpdatedEvent;
use App\Domain\Catalog\Product\Events\SkuRetailPricingUpdatedEvent;
use App\Domain\Catalog\Product\ValueObjects\PriceUpdateItemResult;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Illuminate\Support\Facades\Event;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(UpdateProductSellingPricesUseCase::class)]
#[Group('bypass-finals')]
final class UpdateProductSellingPricesUseCaseTest extends TestCase
{
    private PriceUpdateClientInterface&MockInterface $priceClient;

    private ProductRepositoryInterface&MockInterface $productRepo;

    private LoggerInterface&MockInterface $logger;

    private ProductSyncService&MockInterface $productSyncService;

    private SaleReconciliationDispatcherInterface&MockInterface $saleReconciliationDispatcher;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepo;

    private UpdateProductSellingPricesUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([
            SkuRetailPricingUpdatedEvent::class,
            ProductPricingUpdatedEvent::class,
        ]);

        $this->priceClient = Mockery::mock(PriceUpdateClientInterface::class);
        $this->productRepo = Mockery::mock(ProductRepositoryInterface::class);
        $this->productSyncService = Mockery::mock(ProductSyncService::class)->shouldIgnoreMissing();
        $this->saleReconciliationDispatcher = Mockery::mock(SaleReconciliationDispatcherInterface::class)->shouldIgnoreMissing();
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->saleSettingsRepo = Mockery::mock(SaleSettingsRepositoryInterface::class)->shouldIgnoreMissing();

        $this->useCase = new UpdateProductSellingPricesUseCase(
            priceClient: $this->priceClient,
            productRepo: $this->productRepo,
            productSyncService: $this->productSyncService,
            saleReconciliationDispatcher: $this->saleReconciliationDispatcher,
            saleStatePersistence: new SaleStatePersistenceService($this->saleSettingsRepo, $this->saleReconciliationDispatcher, $this->logger),
            events: Event::getFacadeRoot(),
            logger: $this->logger,
        );
    }

    #[Test]
    public function all_commands_validated_and_api_confirms_all(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null, [
            self::createVariation(1, 'VAR-001', 25.00, null),
        ]);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->andReturn(new PriceUpdateClientResult(
                results: [
                    new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
                    new PriceUpdateItemResult(Sku::fromTrusted('VAR-001'), updated: true, productId: IntId::from(1)),
                ],
            ));

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(30.00)),
            new UpdatePriceCommand(Sku::fromTrusted('VAR-001'), price: Money::inclusive(35.00)),
        ]);

        self::assertSame(2, $result->total);
        self::assertSame(2, $result->succeeded);
        self::assertSame([], $result->skipped);
        self::assertSame([], $result->permanentFailures);
        self::assertSame([], $result->temporaryFailures);

        Event::assertDispatched(SkuRetailPricingUpdatedEvent::class, 2);
        Event::assertDispatched(ProductPricingUpdatedEvent::class, 1);
    }

    #[Test]
    public function all_commands_unchanged_skips_api_call(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(20.00)),
        ]);

        self::assertSame(1, $result->total);
        self::assertSame(0, $result->succeeded);
        self::assertCount(1, $result->skipped);
        self::assertSame('MASTER-001', $result->skipped[0]->sku->value);

        $this->priceClient->shouldNotHaveBeenCalled();

        Event::assertNotDispatched(SkuRetailPricingUpdatedEvent::class);
        Event::assertNotDispatched(ProductPricingUpdatedEvent::class);
    }

    #[Test]
    public function unknown_sku_results_in_permanent_failure(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('UNKNOWN-SKU'), price: Money::inclusive(30.00)),
        ]);

        self::assertSame(1, $result->total);
        self::assertSame(0, $result->succeeded);
        self::assertCount(1, $result->permanentFailures);
        self::assertSame('UNKNOWN-SKU', $result->permanentFailures[0]->sku?->value);
        self::assertStringContainsString('does not belong to product', $result->permanentFailures[0]->error);

        $this->priceClient->shouldNotHaveBeenCalled();
    }

    #[Test]
    public function sale_price_exceeding_base_after_carry_forward_is_permanent_failure(): void
    {
        $product = self::createProduct('MASTER-001', 10.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), salePrice: Money::inclusive(15.00)),
        ]);

        self::assertSame(1, $result->total);
        self::assertSame(0, $result->succeeded);
        self::assertCount(1, $result->permanentFailures);
        self::assertStringContainsString('must be less than', $result->permanentFailures[0]->error);

        $this->priceClient->shouldNotHaveBeenCalled();
    }

    #[Test]
    public function api_updated_false_is_permanent_failure(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->andReturn(new PriceUpdateClientResult(
                results: [
                    new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: false),
                ],
            ));

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(30.00)),
        ]);

        self::assertSame(0, $result->succeeded);
        self::assertCount(1, $result->permanentFailures);
        self::assertStringContainsString('not updated', $result->permanentFailures[0]->error);

        Event::assertNotDispatched(SkuRetailPricingUpdatedEvent::class);
        Event::assertNotDispatched(ProductPricingUpdatedEvent::class);
    }

    #[Test]
    public function transient_transport_failure_classified_as_temporary(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->andReturn(new PriceUpdateClientResult(
                results: [],
                transportFailures: [
                    new ExternalServiceUnavailableException('Shopwired', 60),
                ],
            ));
        $this->productSyncService->expects('refreshById')->andReturn($product);

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(30.00)),
        ]);

        self::assertSame(0, $result->succeeded);
        self::assertCount(1, $result->temporaryFailures);
        self::assertNull($result->temporaryFailures[0]->sku);
        Event::assertNotDispatched(SkuRetailPricingUpdatedEvent::class);
        Event::assertNotDispatched(ProductPricingUpdatedEvent::class);
    }

    #[Test]
    public function prices_shopwired_saved_without_answering_count_as_updated(): void
    {
        $result = $this->loseTheAnswerTo30And35Then(self::createProduct('MASTER-001', 30.00, null, [
            self::createVariation(1, 'VAR-001', 35.00, null),
        ]));

        self::assertSame(2, $result->succeeded);
        self::assertSame([], $result->temporaryFailures);
        self::assertSame(['MASTER-001', 'VAR-001'], self::skusWithPriceEvents());
    }

    #[Test]
    public function a_price_shopwired_did_not_save_stays_a_temporary_failure_beside_one_it_did(): void
    {
        $result = $this->loseTheAnswerTo30And35Then(self::createProduct('MASTER-001', 30.00, null, [
            self::createVariation(1, 'VAR-001', 25.00, null),
        ]));

        self::assertSame(1, $result->succeeded);
        self::assertCount(1, $result->temporaryFailures);
        self::assertSame(['MASTER-001'], self::skusWithPriceEvents());
    }

    #[Test]
    public function a_lost_answer_stays_a_temporary_failure_when_shopwired_cannot_be_read(): void
    {
        $result = $this->loseTheAnswerTo30And35Then(null);

        self::assertSame(0, $result->succeeded);
        self::assertCount(1, $result->temporaryFailures);
        self::assertSame([], self::skusWithPriceEvents());
    }

    private function loseTheAnswerTo30And35Then(?Product $readBack): PriceUpdateResult
    {
        $this->productRepo->expects('getProductByAnySku')->andReturn(self::createProduct('MASTER-001', 20.00, null, [
            self::createVariation(1, 'VAR-001', 25.00, null),
        ]));
        $this->priceClient->expects('updatePrices')->andReturn(new PriceUpdateClientResult(
            results: [],
            transportFailures: [new ExternalServiceUnavailableException('Shopwired')],
        ));
        $refresh = $this->productSyncService->expects('refreshById');
        $readBack === null
            ? $refresh->andThrow(new ExternalServiceUnavailableException('Shopwired'))
            : $refresh->andReturn($readBack);

        return $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(30.00)),
            new UpdatePriceCommand(Sku::fromTrusted('VAR-001'), price: Money::inclusive(35.00)),
        ]);
    }

    /** @return list<string> */
    private static function skusWithPriceEvents(): array
    {
        return \array_values(Event::dispatched(SkuRetailPricingUpdatedEvent::class)
            ->map(static fn(array $arguments): string => $arguments[0]->sku->value)
            ->all());
    }

    #[Test]
    public function mixed_scenario_with_skipped_validated_and_api_result(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null, [
            self::createVariation(1, 'VAR-001', 25.00, null),
            self::createVariation(2, 'VAR-002', 30.00, null),
        ]);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->andReturn(new PriceUpdateClientResult(
                results: [
                    new PriceUpdateItemResult(Sku::fromTrusted('VAR-001'), updated: true, productId: IntId::from(1)),
                ],
            ));

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(20.00)),
            new UpdatePriceCommand(Sku::fromTrusted('VAR-001'), price: Money::inclusive(35.00)),
            new UpdatePriceCommand(Sku::fromTrusted('VAR-UNKNOWN'), price: Money::inclusive(15.00)),
        ]);

        self::assertSame(3, $result->total);
        self::assertSame(1, $result->succeeded);
        self::assertCount(1, $result->skipped);
        self::assertCount(1, $result->permanentFailures);

        Event::assertDispatched(SkuRetailPricingUpdatedEvent::class, 1);
        Event::assertDispatched(ProductPricingUpdatedEvent::class, 1);

        Event::assertDispatched(ProductPricingUpdatedEvent::class, static fn(ProductPricingUpdatedEvent $event): bool => $event->productId->value === 1
                && \count($event->priceChanges) === 1
                && $event->priceChanges[0]->sku->value === 'VAR-001');
    }

    #[Test]
    public function no_events_when_no_skus_confirmed_updated(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->andReturn(new PriceUpdateClientResult(
                results: [
                    new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: false),
                ],
            ));

        $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(30.00)),
        ]);

        Event::assertNotDispatched(SkuRetailPricingUpdatedEvent::class);
        Event::assertNotDispatched(ProductPricingUpdatedEvent::class);
    }

    #[Test]
    public function clearing_sale_price_with_zero_is_detected_as_change(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, 15.00);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->andReturn(new PriceUpdateClientResult(
                results: [
                    new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
                ],
            ));

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), salePrice: Money::inclusive(0.00)),
        ]);

        self::assertSame(1, $result->succeeded);
        self::assertSame([], $result->skipped);

        Event::assertDispatched(SkuRetailPricingUpdatedEvent::class, static fn(SkuRetailPricingUpdatedEvent $event): bool => $event->previousPrices->saleActive()
                && ! $event->newPrices->saleActive());
    }

    #[Test]
    public function removes_a_sale_a_variation_inherits(): void
    {
        $product = self::createProduct('MASTER-001', price: 10.00, salePrice: 12.00, variations: [
            self::createVariation(1, 'VAR-001', price: 20.00, salePrice: null),
        ]);
        self::assertFalse($product->isOnSale());
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->with(Mockery::on(static fn(array $commands): bool => \count($commands) === 1
                && $commands[0]->sku->value === 'VAR-001'
                && $commands[0]->salePrice?->toGross() === 0.0))
            ->andReturn(new PriceUpdateClientResult(
                results: [
                    new PriceUpdateItemResult(Sku::fromTrusted('VAR-001'), updated: true, productId: IntId::from(1)),
                ],
            ));

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('VAR-001'), salePrice: Money::inclusive(0)),
        ]);

        self::assertTrue($result->allSucceeded());
    }

    #[Test]
    public function sale_settings_are_saved_before_the_price_write_reaches_the_api(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);
        $calls = [];

        $this->saleSettingsRepo->expects('save')->andReturnUsing(static function () use (&$calls): void {
            $calls[] = 'save sale settings';
        });
        $this->priceClient->expects('updatePrices')->andReturnUsing(static function () use (&$calls): PriceUpdateClientResult {
            $calls[] = 'write prices';

            return new PriceUpdateClientResult(results: [
                new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
            ]);
        });

        $this->useCase->execute(
            [new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), salePrice: Money::inclusive(15.00))],
            new SaleSettings(saleReason: 'Clearance'),
        );

        self::assertSame(['save sale settings', 'write prices'], $calls);
    }

    #[Test]
    public function new_settings_on_a_running_sale_are_copied_to_shopwired(): void
    {
        $this->productRepo->allows('getProductByAnySku')->andReturn(self::createProduct('MASTER-001', 20.00, 15.00));
        $this->priceClient->expects('updatePrices')->andReturn(new PriceUpdateClientResult(results: [
            new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
        ]));
        $steps = [];
        $this->productSyncService->expects('refreshById')->andReturnUsing(static function () use (&$steps): void {
            $steps[] = 'refresh product';
        });
        $this->saleReconciliationDispatcher->expects('dispatchAddToSale')
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === 1))
            ->andReturnUsing(static function () use (&$steps): void {
                $steps[] = 'copy settings';
            });

        $this->useCase->execute(
            [new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), salePrice: Money::inclusive(12.00))],
            new SaleSettings(saleReason: 'Clearance', saleEndDate: new DateTimeImmutable('2026-12-31')),
        );

        self::assertSame(['refresh product', 'copy settings'], $steps);
    }

    #[Test]
    public function ending_a_sale_does_not_dispatch_add_to_sale(): void
    {
        $this->productRepo->allows('getProductByAnySku')->andReturn(self::createProduct('MASTER-001', 20.00, 15.00));
        $this->priceClient->expects('updatePrices')->andReturn(new PriceUpdateClientResult(results: [
            new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
        ]));
        $this->saleReconciliationDispatcher->shouldNotReceive('dispatchAddToSale');

        $this->useCase->execute(
            [new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), salePrice: Money::inclusive(0.00))],
            SaleSettings::forRemoval(SaleRemovalReason::Manual),
        );
    }

    #[Test]
    public function keeps_the_sale_settings_when_a_sku_stays_on_sale(): void
    {
        $this->productRepo->allows('getProductByAnySku')->andReturn(self::createProduct('MASTER-001', 20.00, 15.00, [
            self::createVariation(1, 'VAR-001', 25.00, 18.00),
        ]));
        $this->priceClient->expects('updatePrices')->andReturn(new PriceUpdateClientResult(results: [
            new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
            new PriceUpdateItemResult(Sku::fromTrusted('VAR-001'), updated: false),
        ]));
        $this->saleSettingsRepo->shouldNotReceive('deleteUnlessSavedAfter');

        $result = $this->useCase->execute(self::clearSales('MASTER-001', 'VAR-001'), SaleSettings::forRemoval(SaleRemovalReason::EndDateReached));

        self::assertSame(1, $result->succeeded);
        self::assertCount(1, $result->permanentFailures);
    }

    #[Test]
    public function deletes_the_sale_settings_once_every_sale_price_is_cleared(): void
    {
        $this->productRepo->allows('getProductByAnySku')->andReturn(self::createProduct('MASTER-001', 20.00, 15.00, [
            self::createVariation(1, 'VAR-001', 25.00, 18.00),
        ]));
        $steps = [];
        $priceWriteAt = null;
        $this->priceClient->expects('updatePrices')->andReturnUsing(static function () use (&$steps, &$priceWriteAt): PriceUpdateClientResult {
            $steps[] = 'write prices';
            $priceWriteAt = new DateTimeImmutable();

            return new PriceUpdateClientResult(results: [
                new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
                new PriceUpdateItemResult(Sku::fromTrusted('VAR-001'), updated: true, productId: IntId::from(1)),
            ]);
        });
        $this->saleSettingsRepo->expects('deleteUnlessSavedAfter')
            ->andReturnUsing(static function (IntId $productId, DateTimeImmutable $time) use (&$steps, &$priceWriteAt): void {
                self::assertSame(1, $productId->value);
                self::assertLessThanOrEqual($priceWriteAt, $time, 'Settings saved during the price write must survive');
                $steps[] = 'delete settings';
            });

        $this->useCase->execute(self::clearSales('MASTER-001', 'VAR-001'), SaleSettings::forRemoval(SaleRemovalReason::EndDateReached));

        self::assertSame(['write prices', 'delete settings'], $steps);
    }

    /**
     * @return iterable<string, array{0: UpdatePriceCommand, 1: ?float, 2: bool}>
     */
    public static function requestsThatWriteNoPrice(): iterable
    {
        $unchanged = new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(20.00));
        $rejected = new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), salePrice: Money::inclusive(25.00));

        yield 'unchanged price, running sale' => [$unchanged, 15.00, true];
        yield 'unchanged price, no sale' => [$unchanged, null, false];
        yield 'rejected sale price, running sale' => [$rejected, 15.00, true];
        yield 'rejected sale price, no sale' => [$rejected, null, false];
    }

    #[Test]
    #[DataProvider('requestsThatWriteNoPrice')]
    public function settings_in_a_request_that_writes_no_price_apply_only_to_a_running_sale(
        UpdatePriceCommand $command,
        ?float $currentSalePrice,
        bool $stored,
    ): void {
        $this->productRepo->allows('getProductByAnySku')->andReturn(self::createProduct('MASTER-001', 20.00, $currentSalePrice));
        $settings = new SaleSettings(saleReason: 'Clearance');
        $this->saleSettingsRepo->expects('save')->times($stored ? 1 : 0);
        $this->saleReconciliationDispatcher->expects('dispatchAddToSale')->times($stored ? 1 : 0);

        $failures = $this->useCase->execute([$command], $settings)->permanentFailures;

        self::assertSame(! $stored, \in_array(
            'Sale settings not saved: the product is not on sale',
            \array_column($failures, 'error'),
            true,
        ));
    }

    #[Test]
    public function stored_settings_are_copied_even_when_the_price_write_throws(): void
    {
        $this->productRepo->allows('getProductByAnySku')->andReturn(self::createProduct('MASTER-001', 20.00, 15.00));
        $this->priceClient->expects('updatePrices')->andThrow(new ExternalServiceUnavailableException('Shopwired'));
        $this->saleReconciliationDispatcher->expects('dispatchAddToSale');
        $this->expectException(ExternalServiceUnavailableException::class);

        $this->useCase->execute(
            [new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), salePrice: Money::inclusive(12.00))],
            new SaleSettings(saleReason: 'Clearance'),
        );
    }

    #[Test]
    public function db_sync_called_after_successful_api_update(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->andReturn(new PriceUpdateClientResult(
                results: [
                    new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
                ],
            ));

        $this->productSyncService->shouldReceive('refreshById')
            ->once()
            ->with(1);

        $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(30.00)),
        ]);
    }

    #[Test]
    public function reconciliation_dispatched_after_successful_api_update(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->andReturn(new PriceUpdateClientResult(
                results: [
                    new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
                ],
            ));

        $this->saleReconciliationDispatcher->shouldReceive('dispatchReconciliation')
            ->once()
            ->withArgs(static fn(IntId $id): bool => $id->value === 1);

        $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(30.00)),
        ]);
    }

    #[Test]
    public function events_still_fire_when_db_sync_throws(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null);
        $this->productRepo->shouldReceive('getProductByAnySku')->once()->andReturn($product);

        $this->priceClient->shouldReceive('updatePrices')
            ->once()
            ->andReturn(new PriceUpdateClientResult(
                results: [
                    new PriceUpdateItemResult(Sku::fromTrusted('MASTER-001'), updated: true, productId: IntId::from(1)),
                ],
            ));

        $this->productSyncService->shouldReceive('refreshById')
            ->once()
            ->andThrow(new ExternalServiceUnavailableException('Shopwired'));

        $result = $this->useCase->execute([
            new UpdatePriceCommand(Sku::fromTrusted('MASTER-001'), price: Money::inclusive(30.00)),
        ]);

        self::assertSame(1, $result->succeeded);
        Event::assertDispatched(SkuRetailPricingUpdatedEvent::class, 1);
        Event::assertDispatched(ProductPricingUpdatedEvent::class, 1);
    }

    /**
     * @return list<UpdatePriceCommand>
     */
    private static function clearSales(string ...$skus): array
    {
        return \array_map(
            static fn(string $sku): UpdatePriceCommand => new UpdatePriceCommand(Sku::fromTrusted($sku), salePrice: Money::inclusive(0.00)),
            \array_values($skus),
        );
    }

    /**
     * @param list<ProductVariation> $variations
     */
    private static function createProduct(
        string $masterSku,
        float $price,
        ?float $salePrice,
        array $variations = [],
    ): Product {
        return new Product(
            id: 1,
            sku: $masterSku,
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: $price,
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
            variations: $variations,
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

    private static function createVariation(
        int $id,
        string $sku,
        ?float $price,
        ?float $salePrice,
    ): ProductVariation {
        return new ProductVariation(
            id: $id,
            productExternalId: 1,
            sku: $sku,
            priceOverride: $price,
            costPrice: null,
            salePrice: $salePrice,
            stock: 50,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }
}
