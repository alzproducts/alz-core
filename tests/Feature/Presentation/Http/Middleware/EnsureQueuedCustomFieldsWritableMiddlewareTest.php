<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Middleware;

use App\Application\Catalog\Services\AdminOnlyFieldLookupService;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateClientResult;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldGeneralSettings;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\Events\ProductPricingUpdatedEvent;
use App\Domain\Catalog\Product\Events\SkuRetailPricingUpdatedEvent;
use App\Domain\Catalog\Product\ValueObjects\PriceUpdateItemResult;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\Shopwired\SetProductFreeDeliveryJob;
use App\Presentation\Http\Middleware\EnsureQueuedCustomFieldsWritableMiddleware;
use App\Presentation\Http\Middleware\QueuedCustomFieldWriteEnum;
use DateTimeImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversClass(EnsureQueuedCustomFieldsWritableMiddleware::class)]
#[CoversClass(QueuedCustomFieldWriteEnum::class)]
#[CoversClass(AdminOnlyFieldLookupService::class)]
#[Group('bypass-finals')]
final class EnsureQueuedCustomFieldsWritableMiddlewareTest extends TestCase
{
    use SendsRoleTokens;

    private const int PRODUCT_ID = 1;

    private const string MASTER_SKU = 'MASTER-001';

    private const string FREE_DELIVERY_FIELD = 'free_delivery';

    private SaleReconciliationDispatcherInterface&MockInterface $saleReconciliationDispatcher;

    private SaleSettingsRepositoryInterface&MockInterface $saleSettingsRepository;

    private MockInterface $securityLogger;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The update controllers also build ShopWired-backed sync use cases these tests never call.
        \config([
            'shopwired.api_key' => 'verify-placeholder',
            'shopwired.api_secret' => 'verify-placeholder',
        ]);

        Queue::fake();
        Event::fake([SkuRetailPricingUpdatedEvent::class, ProductPricingUpdatedEvent::class]);

        Log::clearResolvedInstances();
        Log::spy();
        $this->securityLogger = Mockery::spy();
        Log::shouldReceive('channel')->andReturnUsing(
            fn(?string $channel = null): MockInterface => $channel === 'security' ? $this->securityLogger : Mockery::spy(),
        );

        $this->bindAdminOnlyDefinitions();
        $this->bindPriceWriteSeams();

        $this->fakeSupabaseJwks();
    }

    #[Override]
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    #[Test]
    public function standard_role_setting_free_delivery_gets_403_and_nothing_is_queued(): void
    {
        $this->asRole('standard')
            ->postJson('/api/products/free-delivery', self::freeDeliveryBody())
            ->assertForbidden()
            ->assertExactJson(['error' => ['type' => 'forbidden', 'message' => 'Insufficient role.']]);

        Queue::assertNothingPushed();
    }

    #[Test]
    public function free_delivery_rejection_is_logged_to_the_security_channel(): void
    {
        $this->asRole('standard')
            ->postJson('/api/products/free-delivery', self::freeDeliveryBody())
            ->assertForbidden();

        $this->securityLogger->shouldHaveReceived('warning')->once()->with(
            'User role outside the route role tier',
            Mockery::on(static fn(array $context): bool => $context['event'] === 'api.auth.insufficient_role'
                && $context['role'] === 'standard'
                && $context['path'] === 'api/products/free-delivery'
                && $context['field'] === self::FREE_DELIVERY_FIELD),
        );
    }

    #[Test]
    public function manager_setting_free_delivery_is_accepted_and_the_sync_job_is_queued(): void
    {
        $this->asRole('manager')
            ->postJson('/api/products/free-delivery', self::freeDeliveryBody())
            ->assertSuccessful()
            ->assertJsonPath('jobs_dispatched', 1);

        Queue::assertPushed(SetProductFreeDeliveryJob::class, 1);
        $this->securityLogger->shouldNotHaveReceived('warning');
    }

    #[Test]
    public function standard_role_sending_sale_settings_gets_403_and_no_sale_job_is_queued(): void
    {
        $this->saleReconciliationDispatcher->shouldNotReceive('dispatchReconciliation');
        $this->saleReconciliationDispatcher->shouldNotReceive('dispatchAddToSale');
        $this->saleReconciliationDispatcher->shouldNotReceive('dispatchRemoveFromSale');

        $this->asRole('standard')
            ->putJson('/api/products/' . self::PRODUCT_ID . '/prices', self::saleSettingsBody())
            ->assertForbidden()
            ->assertExactJson(['error' => ['type' => 'forbidden', 'message' => 'Insufficient role.']]);

        Queue::assertNothingPushed();
        $this->securityLogger->shouldHaveReceived('warning')->once()->with(
            'User role outside the route role tier',
            Mockery::on(static fn(array $context): bool => $context['field'] === SaleCustomField::DateStart->value),
        );
    }

    #[Test]
    public function manager_sending_sale_settings_is_accepted_and_sale_reconciliation_is_queued(): void
    {
        $this->saleReconciliationDispatcher->expects('dispatchReconciliation')
            ->once()
            ->with(Mockery::on(static fn(IntId $id): bool => $id->value === self::PRODUCT_ID));

        $this->asRole('manager')
            ->putJson('/api/products/' . self::PRODUCT_ID . '/prices', self::saleSettingsBody())
            ->assertSuccessful();

        $this->securityLogger->shouldNotHaveReceived('warning');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedSaleDateProvider(): iterable
    {
        yield 'ATOM, as alz-core returns it' => ['2026-11-30T00:00:00+00:00'];
        yield 'Y-m-d' => ['2026-11-30'];
    }

    #[Test]
    #[DataProvider('acceptedSaleDateProvider')]
    public function manager_sending_a_sale_date_in_either_supported_format_is_accepted(string $saleStartDate): void
    {
        $this->saleReconciliationDispatcher->expects('dispatchReconciliation')->once();
        $body = self::saleSettingsBody();
        $body['sale_settings']['sale_start_date'] = $saleStartDate;

        $this->asRole('manager')
            ->putJson('/api/products/' . self::PRODUCT_ID . '/prices', $body)
            ->assertSuccessful();
    }

    #[Test]
    public function manager_sending_a_malformed_sale_date_gets_422_on_that_field(): void
    {
        $this->saleReconciliationDispatcher->shouldNotReceive('dispatchReconciliation');
        $body = self::saleSettingsBody();
        $body['sale_settings']['sale_start_date'] = 'not-a-date';

        $this->asRole('manager')
            ->putJson('/api/products/' . self::PRODUCT_ID . '/prices', $body)
            ->assertUnprocessable()
            ->assertJsonPath('error.type', 'validation_error')
            ->assertJsonValidationErrors(['sale_settings.sale_start_date'], 'error.errors');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function nothingToSaveProvider(): iterable
    {
        yield 'no sale_settings key' => [['sku_updates' => []]];
        yield 'null sale_settings' => [['sku_updates' => [], 'sale_settings' => null]];
        yield 'removal settings, which only a cleared sale price acts on' => [
            ['sku_updates' => [], 'sale_settings' => ['sale_reason' => 'Ended', 'removal_reason' => 'manual']],
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[Test]
    #[DataProvider('nothingToSaveProvider')]
    public function a_request_with_neither_sku_updates_nor_sale_settings_is_refused(array $body): void
    {
        $this->asRole('manager')
            ->putJson('/api/products/' . self::PRODUCT_ID . '/prices', $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sku_updates'], 'error.errors');
    }

    #[Test]
    public function manager_sending_sale_settings_without_sku_updates_is_accepted(): void
    {
        $this->saleReconciliationDispatcher->expects('dispatchAddToSale');

        $this->asRole('manager')
            ->putJson('/api/products/' . self::PRODUCT_ID . '/prices', ['sku_updates' => [], 'sale_settings' => ['sale_reason' => 'Clearance']])
            ->assertOk()
            ->assertExactJson(['total' => 0, 'succeeded' => 0, 'skipped' => [], 'permanent_failures' => [], 'temporary_failures' => []]);

        $this->saleSettingsRepository->shouldHaveReceived('save')->once();
    }

    #[Test]
    public function a_camel_case_sale_date_never_reaches_the_sale_write(): void
    {
        $this->saleReconciliationDispatcher->expects('dispatchReconciliation')->once();
        $body = self::saleSettingsBody();
        $body['sale_settings']['saleStartDate'] = 'not-a-date';

        $this->asRole('manager')
            ->putJson('/api/products/' . self::PRODUCT_ID . '/prices', $body)
            ->assertSuccessful();

        $this->saleSettingsRepository->shouldHaveReceived('save')->once()->with(
            Mockery::type(IntId::class),
            Mockery::on(static fn(SaleSettings $settings): bool => $settings->saleReason === 'Clearance' && $settings->saleStartDate === null),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function saleWritingBodyProvider(): iterable
    {
        $saleSettings = ['sale_reason' => 'Clearance'];

        yield 'camelCase saleSettings' => [['sku_updates' => [['sku' => self::MASTER_SKU, 'price' => 25.00]], 'saleSettings' => $saleSettings]];
        yield 'sale price set without sale_settings' => [['sku_updates' => [['sku' => self::MASTER_SKU, 'sale_price' => 15.00]]]];
        yield 'sale price cleared without sale_settings' => [['sku_updates' => [['sku' => self::MASTER_SKU, 'sale_price' => null]]]];
        yield 'camelCase salePrice' => [['skuUpdates' => [['sku' => self::MASTER_SKU, 'salePrice' => 15.00]]]];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[Test]
    #[DataProvider('saleWritingBodyProvider')]
    public function standard_role_reaching_the_sale_write_path_another_way_gets_403(array $body): void
    {
        $this->saleReconciliationDispatcher->shouldNotReceive('dispatchReconciliation');

        $this->asRole('standard')
            ->putJson('/api/products/' . self::PRODUCT_ID . '/prices', $body)
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function priceOnlyBodyProvider(): iterable
    {
        $skuUpdates = [['sku' => self::MASTER_SKU, 'price' => 25.00]];

        yield 'no sale_settings key' => [['sku_updates' => $skuUpdates]];
        yield 'explicit null sale_settings' => [['sku_updates' => $skuUpdates, 'sale_settings' => null]];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[Test]
    #[DataProvider('priceOnlyBodyProvider')]
    public function standard_role_changing_only_the_price_is_accepted(array $body): void
    {
        $this->saleReconciliationDispatcher->expects('dispatchReconciliation')->once();

        $this->asRole('standard')
            ->putJson('/api/products/' . self::PRODUCT_ID . '/prices', $body)
            ->assertSuccessful();

        $this->securityLogger->shouldNotHaveReceived('warning');
    }

    /**
     * @return array<string, mixed>
     */
    private static function freeDeliveryBody(): array
    {
        return ['updates' => [['identifier' => self::MASTER_SKU, 'type' => 'Standard']]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function saleSettingsBody(): array
    {
        return [
            'sku_updates' => [['sku' => self::MASTER_SKU, 'sale_price' => 15.00]],
            'sale_settings' => ['sale_reason' => 'Clearance'],
        ];
    }

    private function bindAdminOnlyDefinitions(): void
    {
        $names = [self::FREE_DELIVERY_FIELD, ...\array_column(SaleCustomField::cases(), 'value')];
        $definitions = \array_map(self::adminOnlyProductDefinition(...), $names, \array_keys($names));

        $repository = Mockery::mock(CustomFieldRepositoryInterface::class);
        $repository->shouldReceive('findByItemType')->andReturnUsing(
            static fn(CustomFieldItemType $type): array => $type === CustomFieldItemType::Product ? $definitions : [],
        );
        $this->app->instance(CustomFieldRepositoryInterface::class, $repository);
    }

    private function bindPriceWriteSeams(): void
    {
        $productRepository = Mockery::mock(ProductRepositoryInterface::class);
        $productRepository->shouldReceive('getProductByAnySku')->andReturn(self::product());
        $productRepository->shouldReceive('getProduct')->andReturn(self::product(salePrice: 15.00));
        $this->app->instance(ProductRepositoryInterface::class, $productRepository);

        $priceClient = Mockery::mock(PriceUpdateClientInterface::class);
        $priceClient->shouldReceive('updatePrices')->andReturn(new PriceUpdateClientResult(results: [
            new PriceUpdateItemResult(Sku::fromTrusted(self::MASTER_SKU), updated: true, productId: IntId::from(self::PRODUCT_ID)),
        ]));
        $this->app->instance(PriceUpdateClientInterface::class, $priceClient);

        $this->saleSettingsRepository = Mockery::mock(SaleSettingsRepositoryInterface::class);
        $this->saleSettingsRepository->shouldReceive('save')->with(
            Mockery::on(static fn(IntId $id): bool => $id->value === self::PRODUCT_ID),
            Mockery::type(SaleSettings::class),
        );
        $this->app->instance(SaleSettingsRepositoryInterface::class, $this->saleSettingsRepository);

        $productSync = Mockery::mock(ProductSyncService::class);
        $productSync->shouldReceive('refreshById');
        $this->app->instance(ProductSyncService::class, $productSync);

        $this->saleReconciliationDispatcher = Mockery::mock(SaleReconciliationDispatcherInterface::class);
        $this->saleReconciliationDispatcher->allows('dispatchAddToSale')->byDefault();
        $this->app->instance(SaleReconciliationDispatcherInterface::class, $this->saleReconciliationDispatcher);
    }

    private static function adminOnlyProductDefinition(string $name, int $index): ConfiguredFieldDefinition
    {
        $id = 100 + $index;

        return new ConfiguredFieldDefinition(
            internalId: new Uuid(\sprintf('00000000-0000-4000-8000-%012d', $id)),
            base: new CustomFieldDefinition(
                shopwiredId: $id,
                name: $name,
                type: CustomFieldType::Text,
                label: $name,
                itemType: CustomFieldItemType::Product,
                sortOrder: $id,
                allowedValues: null,
            ),
            generalSettings: new CustomFieldGeneralSettings(
                tooltip: null,
                selectType: null,
                suggestCommonData: null,
                adminOnly: true,
                validationRule: null,
            ),
            productSettings: null,
        );
    }

    private static function product(?float $salePrice = null): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: self::MASTER_SKU,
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
}
