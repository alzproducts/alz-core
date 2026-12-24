<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Application\Catalog\Queries\ProductDetailQueryParams;
use App\Application\Catalog\Services\AdminOnlyFieldLookupService;
use App\Application\Catalog\UseCases\RefreshBrandViewUseCase;
use App\Application\Catalog\UseCases\RefreshCategoryViewUseCase;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Shopwired\Services\ProductSyncService;
use App\Domain\Catalog\Brand\ValueObjects\BrandLinks;
use App\Domain\Catalog\Brand\ValueObjects\BrandView;
use App\Domain\Catalog\Category\ValueObjects\CategoryLinks;
use App\Domain\Catalog\Category\ValueObjects\CategoryView;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldGeneralSettings;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\Catalog\Product\ValueObjects\ProductLinks;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\ProductViewMeta;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Shopwired\CustomFields\CustomFieldDefinitionRegistry;
use App\Presentation\Http\Api\Controllers\CustomFieldDefinitionController;
use App\Presentation\Http\Api\Support\RequestCallerMapper;
use App\Presentation\Http\Api\Support\VisibleCustomFieldsMapper;
use App\Presentation\Http\Middleware\EnsureCustomFieldsWritableMiddleware;
use DateTimeImmutable;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversClass(FieldAccess::class)]
#[CoversClass(AdminOnlyFieldLookupService::class)]
#[CoversClass(EnsureCustomFieldsWritableMiddleware::class)]
#[CoversClass(RequestCallerMapper::class)]
#[CoversClass(VisibleCustomFieldsMapper::class)]
#[CoversClass(CustomFieldDefinitionController::class)]
#[Group('bypass-finals')]
final class AdminOnlyCustomFieldsTest extends TestCase
{
    use SendsRoleTokens;

    private const int ITEM_WITH_VALUE = 1;

    private const int ITEM_WITHOUT_VALUE = 2;

    private const string ADMIN_ONLY_FIELD = 'secret';

    private const string PUBLIC_FIELD = 'public_note';

    /** Recreated in ShopWired: a stale admin-only definition, then a public one that sorts after it. */
    private const string DUPLICATE_FIELD = 'recreated';

    private const string DESCRIPTION_2_FIELD = 'description_2';

    /** PHP casts this array key to int; the write check must still match it. */
    private const string NUMERIC_ADMIN_ONLY_FIELD = '2024';

    private const int MISSING_DEFINITION_ID = 12345;

    private const array ITEM_TYPES = [
        'products' => CustomFieldItemType::Product,
        'categories' => CustomFieldItemType::Category,
        'brands' => CustomFieldItemType::Brand,
    ];

    private CustomFieldRepositoryInterface&MockInterface $customFieldRepository;

    private ProductUpdateClientInterface&MockInterface $productUpdateClient;

    private CategoryUpdateClientInterface&MockInterface $categoryUpdateClient;

    private BrandUpdateClientInterface&MockInterface $brandUpdateClient;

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

        Log::clearResolvedInstances();
        Log::spy();
        $this->securityLogger = Mockery::spy();
        Log::shouldReceive('channel')->andReturnUsing(
            fn(?string $channel = null): MockInterface => $channel === 'security' ? $this->securityLogger : Mockery::spy(),
        );

        $this->bindDefinitions();
        $this->bindItemRepositories();
        $this->bindUpdateClients();

        $this->fakeSupabaseJwks();
    }

    #[Override]
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function itemTypeProvider(): iterable
    {
        foreach (\array_keys(self::ITEM_TYPES) as $segment) {
            yield $segment => [$segment];
        }
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function itemTypeAndItemProvider(): iterable
    {
        foreach (\array_keys(self::ITEM_TYPES) as $segment) {
            yield "{$segment} holding a value" => [$segment, self::ITEM_WITH_VALUE];
            yield "{$segment} holding none" => [$segment, self::ITEM_WITHOUT_VALUE];
        }
    }

    #[Test]
    #[DataProvider('itemTypeAndItemProvider')]
    public function standard_role_never_sees_an_admin_only_field_on_custom_fields_or_show(string $segment, int $itemId): void
    {
        $customFields = $this->asRole('standard')->getJson("/api/{$segment}/{$itemId}/custom-fields")->assertOk();
        $show = $this->asRole('standard')->getJson("/api/{$segment}/{$itemId}?include=custom_fields")->assertOk();

        self::assertNotContains(self::ADMIN_ONLY_FIELD, self::names($customFields->json('data')));
        self::assertContains(self::PUBLIC_FIELD, self::names($customFields->json('data')));
        self::assertNotContains(self::ADMIN_ONLY_FIELD, self::names($show->json('data.custom_fields')));
        self::assertContains(self::PUBLIC_FIELD, self::names($show->json('data.custom_fields')));
    }

    #[Test]
    #[DataProvider('itemTypeProvider')]
    public function manager_sees_an_admin_only_field_holding_a_value_on_custom_fields_and_show(string $segment): void
    {
        $item = self::ITEM_WITH_VALUE;
        $customFields = $this->asRole('manager')->getJson("/api/{$segment}/{$item}/custom-fields")->assertOk();
        $show = $this->asRole('manager')->getJson("/api/{$segment}/{$item}?include=custom_fields")->assertOk();

        self::assertContains(self::ADMIN_ONLY_FIELD, self::names($customFields->json('data')));
        self::assertContains(self::ADMIN_ONLY_FIELD, self::names($show->json('data.custom_fields')));
    }

    #[Test]
    #[DataProvider('itemTypeProvider')]
    public function manager_sees_an_unset_admin_only_field_only_as_a_custom_fields_placeholder(string $segment): void
    {
        $item = self::ITEM_WITHOUT_VALUE;
        $customFields = $this->asRole('manager')->getJson("/api/{$segment}/{$item}/custom-fields")->assertOk();
        $show = $this->asRole('manager')->getJson("/api/{$segment}/{$item}?include=custom_fields")->assertOk();

        $placeholder = \array_values(\array_filter(
            (array) $customFields->json('data'),
            static fn(array $field): bool => $field['name'] === self::ADMIN_ONLY_FIELD,
        ));
        self::assertCount(1, $placeholder);
        self::assertNull($placeholder[0]['value']);
        self::assertNotContains(self::ADMIN_ONLY_FIELD, self::names($show->json('data.custom_fields')));
    }

    #[Test]
    #[DataProvider('itemTypeAndItemProvider')]
    public function standard_role_never_sees_an_admin_only_field_whose_public_duplicate_sorts_last(string $segment, int $itemId): void
    {
        $customFields = $this->asRole('standard')->getJson("/api/{$segment}/{$itemId}/custom-fields")->assertOk();
        $show = $this->asRole('standard')->getJson("/api/{$segment}/{$itemId}?include=custom_fields")->assertOk();

        self::assertNotContains(self::DUPLICATE_FIELD, self::names($customFields->json('data')));
        self::assertNotContains(self::DUPLICATE_FIELD, self::names($show->json('data.custom_fields')));
    }

    #[Test]
    #[DataProvider('itemTypeProvider')]
    public function manager_sees_an_admin_only_field_whose_public_duplicate_sorts_last(string $segment): void
    {
        $item = self::ITEM_WITH_VALUE;
        $customFields = $this->asRole('manager')->getJson("/api/{$segment}/{$item}/custom-fields")->assertOk();
        $show = $this->asRole('manager')->getJson("/api/{$segment}/{$item}?include=custom_fields")->assertOk();

        self::assertContains('recreated-value', \array_column((array) $customFields->json('data'), 'value', 'name'));
        self::assertSame('recreated-value', \array_column((array) $show->json('data.custom_fields'), 'value', 'name')[self::DUPLICATE_FIELD]);
    }

    #[Test]
    public function standard_role_cannot_list_or_show_an_admin_only_definition(): void
    {
        $list = $this->asRole('standard')->getJson('/api/catalog/custom-field-definitions')->assertOk();

        self::assertNotContains(self::ADMIN_ONLY_FIELD, self::names($list->json('data')));
        self::assertContains(self::PUBLIC_FIELD, self::names($list->json('data')));

        $hidden = $this->asRole('standard')
            ->getJson('/api/catalog/custom-field-definitions/' . self::definitionId(CustomFieldItemType::Product, adminOnly: true))
            ->assertNotFound();
        $missing = $this->asRole('standard')
            ->getJson('/api/catalog/custom-field-definitions/' . self::MISSING_DEFINITION_ID)
            ->assertNotFound();

        self::assertSame($missing->json(), $hidden->json());
    }

    #[Test]
    public function manager_can_list_and_show_an_admin_only_definition(): void
    {
        $list = $this->asRole('manager')->getJson('/api/catalog/custom-field-definitions')->assertOk();

        self::assertContains(self::ADMIN_ONLY_FIELD, self::names($list->json('data')));

        $this->asRole('manager')
            ->getJson('/api/catalog/custom-field-definitions/' . self::definitionId(CustomFieldItemType::Product, adminOnly: true))
            ->assertOk()
            ->assertJsonPath('data.name', self::ADMIN_ONLY_FIELD);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function writeProvider(): iterable
    {
        foreach (\array_keys(self::ITEM_TYPES) as $segment) {
            yield "{$segment} setting a value" => [$segment, 'classified'];
            yield "{$segment} clearing with null" => [$segment, null];
        }
    }

    #[Test]
    #[DataProvider('writeProvider')]
    public function standard_role_writing_an_admin_only_field_gets_403_before_shopwired_is_called(string $segment, ?string $value): void
    {
        $this->productUpdateClient->shouldNotReceive('updateCustomFields');
        $this->categoryUpdateClient->shouldNotReceive('updateCustomFields');
        $this->brandUpdateClient->shouldNotReceive('updateCustomFields');

        $this->asRole('standard')
            ->putJson("/api/{$segment}/" . self::ITEM_WITH_VALUE . '/custom-fields', [
                'custom_fields' => [self::PUBLIC_FIELD => 'fine', self::ADMIN_ONLY_FIELD => $value],
            ])
            ->assertForbidden()
            ->assertExactJson(['error' => ['type' => 'forbidden', 'message' => 'Insufficient role.']]);
    }

    #[Test]
    #[DataProvider('itemTypeProvider')]
    public function admin_only_write_rejection_is_logged_to_the_security_channel(string $segment): void
    {
        $path = "api/{$segment}/" . self::ITEM_WITH_VALUE . '/custom-fields';

        $this->asRole('standard')
            ->putJson('/' . $path, ['custom_fields' => [self::ADMIN_ONLY_FIELD => 'classified']])
            ->assertForbidden();

        $this->securityLogger->shouldHaveReceived('warning')->once()->with(
            'User role outside the route role tier',
            Mockery::on(static fn(array $context): bool => $context['event'] === 'api.auth.insufficient_role'
                && \is_string($context['user_id']) && $context['user_id'] !== ''
                && \is_string($context['email']) && $context['email'] !== ''
                && $context['role'] === 'standard'
                && $context['path'] === $path
                && \array_key_exists('ip', $context)
                && $context['field'] === self::ADMIN_ONLY_FIELD),
        );
    }

    #[Test]
    public function standard_role_writing_a_numeric_named_admin_only_field_gets_403(): void
    {
        $this->productUpdateClient->shouldNotReceive('updateCustomFields');

        $this->asRole('standard')
            ->putJson('/api/products/' . self::ITEM_WITH_VALUE . '/custom-fields', [
                'custom_fields' => [self::NUMERIC_ADMIN_ONLY_FIELD => 'classified'],
            ])
            ->assertForbidden();

        $this->securityLogger->shouldHaveReceived('warning')->once()->with(
            'User role outside the route role tier',
            Mockery::on(static fn(array $context): bool => $context['field'] === self::NUMERIC_ADMIN_ONLY_FIELD),
        );
    }

    #[Test]
    public function standard_role_writing_only_visible_fields_gets_204(): void
    {
        $body = [self::PUBLIC_FIELD => 'fine'];
        $this->productUpdateClient->shouldReceive('updateCustomFields')->once()->with(self::ITEM_WITH_VALUE, $body);

        $this->asRole('standard')
            ->putJson('/api/products/' . self::ITEM_WITH_VALUE . '/custom-fields', ['custom_fields' => $body])
            ->assertNoContent();

        $this->securityLogger->shouldNotHaveReceived('warning');
    }

    #[Test]
    #[DataProvider('itemTypeProvider')]
    public function manager_writing_an_admin_only_field_gets_204(string $segment): void
    {
        $body = [self::ADMIN_ONLY_FIELD => 'classified'];
        $client = match ($segment) {
            'products' => $this->productUpdateClient,
            'categories' => $this->categoryUpdateClient,
            default => $this->brandUpdateClient,
        };
        $client->shouldReceive('updateCustomFields')->once()->with(self::ITEM_WITH_VALUE, $body);

        $this->asRole('manager')
            ->putJson("/api/{$segment}/" . self::ITEM_WITH_VALUE . '/custom-fields', ['custom_fields' => $body])
            ->assertNoContent();
    }

    #[Test]
    public function brand_description2_is_hidden_from_standard_when_its_definition_is_admin_only(): void
    {
        $standard = $this->asRole('standard')->getJson('/api/brands/' . self::ITEM_WITH_VALUE . '?include=description')->assertOk();
        $manager = $this->asRole('manager')->getJson('/api/brands/' . self::ITEM_WITH_VALUE . '?include=description')->assertOk();

        self::assertArrayHasKey('description', (array) $standard->json('data'));
        self::assertArrayNotHasKey('description2', (array) $standard->json('data'));
        self::assertSame('<p>Secondary</p>', $manager->json('data.description2'));
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $rows): array
    {
        self::assertIsArray($rows);

        return \array_values(\array_map(static fn(array $row): string => $row['name'], $rows));
    }

    private function bindDefinitions(): void
    {
        $this->customFieldRepository = Mockery::mock(CustomFieldRepositoryInterface::class);
        $all = self::allDefinitions();

        $this->customFieldRepository->shouldReceive('findAll')->andReturn($all);
        $this->customFieldRepository->shouldReceive('findByItemType')->andReturnUsing(
            static fn(CustomFieldItemType $type): array => \array_values(\array_filter(
                $all,
                static fn(ConfiguredFieldDefinition $definition): bool => $definition->base->itemType === $type,
            )),
        );
        $this->customFieldRepository->shouldReceive('findByExternalId')->andReturnUsing(
            static fn(int $id): ConfiguredFieldDefinition => \array_find(
                $all,
                static fn(ConfiguredFieldDefinition $definition): bool => $definition->base->shopwiredId === $id,
            ) ?? throw new RecordNotFoundException('custom_field_definition', $id),
        );

        $this->app->instance(CustomFieldRepositoryInterface::class, $this->customFieldRepository);
    }

    private function bindItemRepositories(): void
    {
        $productRepository = Mockery::mock(ProductRepositoryInterface::class);
        $productRepository->shouldReceive('findProductView')->andReturnUsing(
            fn(ProductDetailQueryParams $query): ProductView => $this->productView($query->productId->value),
        );
        $productRepository->shouldReceive('findDetailedProductView')->andReturnUsing(
            fn(IntId $id): ProductView => $this->productView($id->value),
        );
        $this->app->instance(ProductRepositoryInterface::class, $productRepository);

        $categoryRepository = Mockery::mock(CategoryRepositoryInterface::class);
        $categoryRepository->shouldReceive('findCategoryForApi')->andReturnUsing(
            fn(IntId $id): CategoryView => $this->categoryView($id->value),
        );
        $this->app->instance(CategoryRepositoryInterface::class, $categoryRepository);

        $brandRepository = Mockery::mock(BrandRepositoryInterface::class);
        $brandRepository->shouldReceive('findBrandForApi')->andReturnUsing(
            fn(IntId $id): BrandView => $this->brandView($id->value),
        );
        $this->app->instance(BrandRepositoryInterface::class, $brandRepository);
    }

    private function bindUpdateClients(): void
    {
        $this->productUpdateClient = Mockery::mock(ProductUpdateClientInterface::class);
        $this->categoryUpdateClient = Mockery::mock(CategoryUpdateClientInterface::class);
        $this->brandUpdateClient = Mockery::mock(BrandUpdateClientInterface::class);
        $productSync = Mockery::mock(ProductSyncService::class);
        $productSync->shouldReceive('refreshById')->byDefault();
        $categoryRefresh = Mockery::mock(RefreshCategoryViewUseCase::class);
        $categoryRefresh->shouldReceive('execute')->byDefault();
        $brandRefresh = Mockery::mock(RefreshBrandViewUseCase::class);
        $brandRefresh->shouldReceive('execute')->byDefault();

        $this->app->instance(ProductUpdateClientInterface::class, $this->productUpdateClient);
        $this->app->instance(CategoryUpdateClientInterface::class, $this->categoryUpdateClient);
        $this->app->instance(BrandUpdateClientInterface::class, $this->brandUpdateClient);
        $this->app->instance(ProductSyncService::class, $productSync);
        $this->app->instance(RefreshCategoryViewUseCase::class, $categoryRefresh);
        $this->app->instance(RefreshBrandViewUseCase::class, $brandRefresh);
    }

    /**
     * @return list<ConfiguredFieldDefinition>
     */
    private static function allDefinitions(): array
    {
        $definitions = [];
        foreach (self::ITEM_TYPES as $type) {
            $definitions[] = self::definition($type, self::ADMIN_ONLY_FIELD, adminOnly: true);
            $definitions[] = self::definition($type, self::PUBLIC_FIELD, adminOnly: false);
            $definitions[] = self::definition($type, self::DUPLICATE_FIELD, adminOnly: true);
            $definitions[] = self::definition($type, self::DUPLICATE_FIELD, adminOnly: false);
        }
        $definitions[] = self::definition(CustomFieldItemType::Brand, self::DESCRIPTION_2_FIELD, adminOnly: true);
        $definitions[] = self::definition(CustomFieldItemType::Product, self::NUMERIC_ADMIN_ONLY_FIELD, adminOnly: true);

        return $definitions;
    }

    private static function definitionId(CustomFieldItemType $type, bool $adminOnly, string $name = ''): int
    {
        $typeOffset = \array_search($type, \array_values(self::ITEM_TYPES), true);

        return match (true) {
            $name === self::DESCRIPTION_2_FIELD => 99,
            $name === self::NUMERIC_ADMIN_ONLY_FIELD => 98,
            $name === self::DUPLICATE_FIELD => 50 + ((int) $typeOffset * 10) + ($adminOnly ? 1 : 2),
            default => 10 + ((int) $typeOffset * 10) + ($adminOnly ? 1 : 2),
        };
    }

    private static function definition(CustomFieldItemType $type, string $name, bool $adminOnly): ConfiguredFieldDefinition
    {
        $id = self::definitionId($type, $adminOnly, $name);

        return new ConfiguredFieldDefinition(
            internalId: new Uuid(\sprintf('00000000-0000-4000-8000-%012d', $id)),
            base: new CustomFieldDefinition(
                shopwiredId: $id,
                name: $name,
                type: CustomFieldType::Text,
                label: $name,
                itemType: $type,
                sortOrder: $id,
                allowedValues: null,
            ),
            generalSettings: new CustomFieldGeneralSettings(
                tooltip: null,
                selectType: null,
                suggestCommonData: null,
                adminOnly: $adminOnly,
                validationRule: null,
            ),
            productSettings: null,
        );
    }

    private static function values(CustomFieldItemType $type, int $itemId): CustomFieldValueList
    {
        $values = [new StringCustomFieldValue(self::definition($type, self::PUBLIC_FIELD, adminOnly: false), 'visible')];
        if ($itemId === self::ITEM_WITH_VALUE) {
            $values[] = new StringCustomFieldValue(self::definition($type, self::ADMIN_ONLY_FIELD, adminOnly: true), 'classified');
            // The registry binds a value to the last same-name definition, here the public one.
            $bound = CustomFieldDefinitionRegistry::forItemType(self::allDefinitions(), $type)->findByName(self::DUPLICATE_FIELD);
            self::assertNotNull($bound);
            self::assertFalse($bound->isAdminOnly());
            $values[] = new StringCustomFieldValue($bound, 'recreated-value');
        }

        return CustomFieldValueList::from($values);
    }

    private function productView(int $id): ProductView
    {
        return new ProductView(
            externalId: $id,
            sku: null,
            gtin: null,
            title: 'Product ' . $id,
            description: null,
            slug: 'product-' . $id,
            links: new ProductLinks(publicUrl: 'https://example.com/p/' . $id, editWebsiteUrl: 'https://example.com/admin/p/' . $id),
            price: 9.99,
            costPrice: null,
            salePrice: null,
            rrp: null,
            effectivePrice: 9.99,
            isOnSale: false,
            profitMarginPercent: null,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: null,
            images: [],
            customFields: self::values(CustomFieldItemType::Product, $id),
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
            meta: new ProductViewMeta([], null, null),
            hasAnySale: false,
            parentAvailableStock: 0,
            parentPhysicalStock: 0,
            derivationVariations: null,
        );
    }

    private function categoryView(int $id): CategoryView
    {
        return new CategoryView(
            id: IntId::from($id),
            title: 'Category ' . $id,
            slug: 'category-' . $id,
            links: new CategoryLinks(publicUrl: 'https://example.com/c/' . $id, editWebsiteUrl: 'https://example.com/admin/c/' . $id),
            active: true,
            featured: false,
            sortOrder: 0,
            metaTitle: null,
            metaDescription: null,
            image: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            customFields: self::values(CustomFieldItemType::Category, $id),
        );
    }

    private function brandView(int $id): BrandView
    {
        return new BrandView(
            id: IntId::from($id),
            title: 'Brand ' . $id,
            slug: 'brand-' . $id,
            links: new BrandLinks(publicUrl: 'https://example.com/b/' . $id, editWebsiteUrl: 'https://example.com/admin/b/' . $id),
            active: true,
            featured: false,
            sortOrder: 0,
            metaTitle: null,
            metaDescription: null,
            image: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            description: 'Primary',
            description2: '<p>Secondary</p>',
            customFields: self::values(CustomFieldItemType::Brand, $id),
        );
    }
}
