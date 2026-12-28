<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Shopwired\SaleManagement\UseCases\AddProductToSaleUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\ReconcileProductSaleStateUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\RemoveProductFromSaleUseCase;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Shopwired\Repositories\EloquentProductRepository;
use App\Infrastructure\Shopwired\Repositories\SaleStateDriftQuery;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentProductRepository::class)]
#[CoversClass(SaleStateDriftQuery::class)]
final class SaleStateDriftQueryTest extends TestCase
{
    use DatabaseTransactions;

    private const int SALE_CATEGORY_ID = 2147470900;

    private const int PRODUCT_ID = 2147470101;

    private const int OTHER_PRODUCT_ID = 2147470102;

    private const int AGREEING_ON_SALE_ID = 2147470103;

    private const int AGREEING_OFF_SALE_ID = 2147470104;

    private const float PRICE = 20.0;

    private const float SALE_PRICE = 15.0;

    private const array FILLED_SALE_FIELDS = [
        SaleCustomField::DateStart->value => 1774224000,
        SaleCustomField::DateEnd->value => null,
        SaleCustomField::Reason->value => 'Clearance',
        SaleCustomField::Comments->value => '',
        SaleCustomField::EndsStock->value => '',
    ];

    private const array EMPTY_SALE_FIELDS = [
        SaleCustomField::DateStart->value => null,
        SaleCustomField::DateEnd->value => null,
        SaleCustomField::Reason->value => '',
        SaleCustomField::Comments->value => '',
        SaleCustomField::EndsStock->value => '',
    ];

    private ProductRepositoryInterface $repository;

    private SaleSettingsRepositoryInterface $saleSettings;

    /** @var array<string, mixed> */
    private array $shopwiredCustomFields = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('shopwired.sale_category_id', self::SALE_CATEGORY_ID);
        $this->mock(CustomFieldRepositoryInterface::class, static function (MockInterface $mock): void {
            $mock->allows('findAll')->andReturn(self::saleFieldDefinitions());
        });
        $this->repository = $this->app->make(ProductRepositoryInterface::class);
        $this->saleSettings = $this->app->make(SaleSettingsRepositoryInterface::class);
    }

    #[Test]
    public function hourly_check_finds_leftover_sale_fields_and_missing_settings(): void
    {
        $this->insertProduct(self::PRODUCT_ID, onSale: false, customFields: self::FILLED_SALE_FIELDS);
        $this->insertProduct(self::OTHER_PRODUCT_ID, onSale: true, customFields: self::FILLED_SALE_FIELDS);
        $this->insertProduct(self::AGREEING_ON_SALE_ID, onSale: true, customFields: self::FILLED_SALE_FIELDS);
        $this->saveSettings(self::AGREEING_ON_SALE_ID);
        $this->insertProduct(self::AGREEING_OFF_SALE_ID, onSale: false, customFields: self::EMPTY_SALE_FIELDS);

        self::assertSame([self::PRODUCT_ID, self::OTHER_PRODUCT_ID], $this->foundByHourlyCheck());
    }

    /** @return iterable<string, array{SaleCustomField, string|int}> */
    public static function filledSaleFields(): iterable
    {
        yield 'start date' => [SaleCustomField::DateStart, 1774224000];
        yield 'end date' => [SaleCustomField::DateEnd, 1774224000];
        yield 'reason' => [SaleCustomField::Reason, 'Clearance'];
        yield 'comments' => [SaleCustomField::Comments, 'End of line'];
        yield 'ends at stock' => [SaleCustomField::EndsStock, '0'];
    }

    #[Test]
    #[DataProvider('filledSaleFields')]
    public function any_one_filled_sale_field_counts_as_left_over(SaleCustomField $field, string|int $value): void
    {
        $this->insertProduct(self::PRODUCT_ID, onSale: false, customFields: [...self::EMPTY_SALE_FIELDS, $field->value => $value]);

        self::assertSame([self::PRODUCT_ID], $this->foundByHourlyCheck());
    }

    #[Test]
    public function leaves_a_recent_settings_row_alone(): void
    {
        $this->insertProduct(self::PRODUCT_ID, onSale: false, customFields: self::EMPTY_SALE_FIELDS);
        $this->saveSettings(self::PRODUCT_ID, CarbonImmutable::now()->subHours(23));
        $this->insertProduct(self::OTHER_PRODUCT_ID, onSale: false, customFields: self::EMPTY_SALE_FIELDS);
        $this->saveSettings(self::OTHER_PRODUCT_ID, CarbonImmutable::now()->subHours(24));

        self::assertSame([self::OTHER_PRODUCT_ID], $this->foundByHourlyCheck());
    }

    #[Test]
    public function an_old_settings_row_saved_again_counts_as_recent(): void
    {
        $this->insertProduct(self::PRODUCT_ID, onSale: false, customFields: self::EMPTY_SALE_FIELDS);
        $this->saveSettings(self::PRODUCT_ID, CarbonImmutable::now()->subDays(30));
        $this->saveSettings(self::PRODUCT_ID);

        self::assertSame([], $this->foundByHourlyCheck());
    }

    #[Test]
    public function clearing_left_over_sale_fields_keeps_the_settings_row_of_a_sale_that_may_be_starting(): void
    {
        $this->insertProduct(self::PRODUCT_ID, onSale: false, customFields: self::FILLED_SALE_FIELDS);
        $this->saveSettings(self::PRODUCT_ID, CarbonImmutable::now()->subHours(23));
        $this->fakeShopwired(false, self::FILLED_SALE_FIELDS);
        self::assertSame([self::PRODUCT_ID], $this->foundByHourlyCheck());

        $this->app->make(ReconcileProductSaleStateUseCase::class)->execute(IntId::from(self::PRODUCT_ID));

        self::assertSame([], $this->foundByHourlyCheck());
        self::assertSame('', $this->shopwiredCustomFields[SaleCustomField::Reason->value]);
        self::assertNotNull($this->saleSettings->findByProduct(IntId::from(self::PRODUCT_ID)));
    }

    #[Test]
    public function ending_a_sale_deletes_its_settings_but_not_ones_saved_since(): void
    {
        $endedAt = CarbonImmutable::now()->subMinute();
        $this->saveSettings(self::PRODUCT_ID, $endedAt);
        $this->saveSettings(self::OTHER_PRODUCT_ID, $endedAt->addSecond());

        $this->saleSettings->deleteUnlessSavedAfter(IntId::from(self::PRODUCT_ID), $endedAt);
        $this->saleSettings->deleteUnlessSavedAfter(IntId::from(self::OTHER_PRODUCT_ID), $endedAt);

        self::assertNull($this->saleSettings->findByProduct(IntId::from(self::PRODUCT_ID)));
        self::assertNotNull($this->saleSettings->findByProduct(IntId::from(self::OTHER_PRODUCT_ID)));
    }

    /** @return iterable<string, array{bool, array<string, mixed>, bool}> */
    public static function mismatches(): iterable
    {
        yield 'sale fields left after a sale' => [false, self::FILLED_SALE_FIELDS, false];
        yield 'settings row left after a sale' => [false, self::EMPTY_SALE_FIELDS, true];
        yield 'on sale with no settings row' => [true, self::FILLED_SALE_FIELDS, false];
        yield 'on sale with no sale fields' => [true, self::EMPTY_SALE_FIELDS, true];
        yield 'on sale with sale fields ShopWired never had' => [true, [], true];
    }

    /** @param array<string, mixed> $customFields */
    #[Test]
    #[DataProvider('mismatches')]
    public function a_corrected_product_is_not_found_again(bool $onSale, array $customFields, bool $hasOldSettingsRow): void
    {
        $this->insertProduct(self::PRODUCT_ID, $onSale, $customFields);
        if ($hasOldSettingsRow) {
            $this->saveSettings(self::PRODUCT_ID, CarbonImmutable::now()->subDays(2));
        }
        $this->fakeShopwired($onSale, $customFields);
        self::assertSame([self::PRODUCT_ID], $this->foundByHourlyCheck());

        $this->app->make(ReconcileProductSaleStateUseCase::class)->execute(IntId::from(self::PRODUCT_ID));

        self::assertSame([], $this->foundByHourlyCheck());
        self::assertSame($onSale, $this->saleSettings->findByProduct(IntId::from(self::PRODUCT_ID)) !== null);
        self::assertSame($onSale ? 'Clearance' : '', $this->shopwiredCustomFields[SaleCustomField::Reason->value]);
    }

    /** @return list<int> the test's own products the bulk query returns; each is also checked one by one */
    private function foundByHourlyCheck(): array
    {
        $ids = [self::PRODUCT_ID, self::OTHER_PRODUCT_ID, self::AGREEING_ON_SALE_ID, self::AGREEING_OFF_SALE_ID];
        $found = \array_values(\array_intersect($ids, $this->repository->getAllProductsWithSaleStateDrift(self::SALE_CATEGORY_ID)));

        $foundOneByOne = \array_values(\array_filter(
            $ids,
            fn(int $id): bool => $this->repository->hasSaleStateDrift(IntId::from($id), self::SALE_CATEGORY_ID),
        ));
        self::assertSame($found, $foundOneByOne);

        return $found;
    }

    private function saveSettings(int $productId, ?CarbonImmutable $savedAt = null): void
    {
        CarbonImmutable::withTestNow($savedAt ?? CarbonImmutable::now(), fn() => $this->saleSettings->save(
            IntId::from($productId),
            new SaleSettings(saleReason: 'Clearance'),
        ));
    }

    /** @param array<string, mixed> $customFields */
    private function insertProduct(int $externalId, bool $onSale, array $customFields): void
    {
        $now = \now();
        DB::table('shopwired.products')->insert([
            'external_id' => $externalId,
            'sku' => 'SALE-DRIFT-' . $externalId,
            'title' => 'Sale drift product',
            'slug' => 'sale-drift-' . $externalId,
            'url' => '/sale-drift-' . $externalId,
            'price' => self::PRICE,
            'sale_price' => $onSale ? self::SALE_PRICE : null,
            'stock' => 0,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => \json_encode(self::categoryIds($onSale)),
            'custom_fields' => \json_encode($customFields),
            'shopwired_created_at' => $now,
            'shopwired_updated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @return list<int> */
    private static function categoryIds(bool $onSale): array
    {
        return $onSale ? [self::SALE_CATEGORY_ID] : [];
    }

    /**
     * ShopWired holding the product's custom fields, with the correction jobs run at once.
     *
     * @param array<string, mixed> $customFields
     */
    private function fakeShopwired(bool $onSale, array $customFields): void
    {
        $this->shopwiredCustomFields = $customFields;

        $this->mock(ProductClientInterface::class, function (MockInterface $mock) use ($onSale): void {
            $mock->allows('getProductById')->andReturnUsing(fn(): Product => $this->shopwiredProduct($onSale));
        });
        $this->mock(ProductUpdateClientInterface::class, function (MockInterface $mock): void {
            $mock->allows('updateCustomFields')->andReturnUsing(function (int $productId, array $fields): void {
                $this->shopwiredCustomFields = [...$this->shopwiredCustomFields, ...$fields];
            });
        });
        $this->mock(SaleReconciliationDispatcherInterface::class, function (MockInterface $mock): void {
            $mock->allows('dispatchAddToSale')->andReturnUsing(fn(IntId $id) => $this->app->make(AddProductToSaleUseCase::class)->execute($id));
            $mock->allows('dispatchRemoveFromSale')->andReturnUsing(fn(IntId $id) => $this->app->make(RemoveProductFromSaleUseCase::class)->execute($id));
        });
        $this->mock(ProductFieldUpdateClientInterface::class)->shouldNotReceive('update');
    }

    /** @return list<ConfiguredFieldDefinition> */
    private static function saleFieldDefinitions(): array
    {
        return \array_map(static fn(SaleCustomField $field, int $i): ConfiguredFieldDefinition => new ConfiguredFieldDefinition(
            internalId: new Uuid(\sprintf('00000000-0000-4000-8000-%012d', $i + 1)),
            base: new CustomFieldDefinition(
                shopwiredId: $i + 1,
                name: $field->value,
                type: \in_array($field, [SaleCustomField::DateStart, SaleCustomField::DateEnd], true) ? CustomFieldType::Date : CustomFieldType::Text,
                label: null,
                itemType: CustomFieldItemType::Product,
                sortOrder: $i,
                allowedValues: null,
            ),
            generalSettings: null,
            productSettings: null,
        ), SaleCustomField::cases(), \array_keys(SaleCustomField::cases()));
    }

    private function shopwiredProduct(bool $onSale): Product
    {
        $now = new DateTimeImmutable();

        return new Product(
            id: self::PRODUCT_ID,
            sku: 'SALE-DRIFT-' . self::PRODUCT_ID,
            gtin: null,
            title: 'Sale drift product',
            description: null,
            slug: 'sale-drift-' . self::PRODUCT_ID,
            url: '/sale-drift-' . self::PRODUCT_ID,
            price: self::PRICE,
            costPrice: null,
            salePrice: $onSale ? self::SALE_PRICE : null,
            comparePrice: null,
            stock: 0,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: self::categoryIds($onSale),
            variations: null,
            images: [],
            rawCustomFields: $this->shopwiredCustomFields,
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: $now,
            updatedAt: $now,
        );
    }
}
