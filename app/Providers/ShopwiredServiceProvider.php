<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Catalog\UseCases\UpdateBrandCustomFieldsUseCase;
use App\Application\Catalog\UseCases\UpdateCategoryCustomFieldsUseCase;
use App\Application\Catalog\UseCases\UpdateProductCustomFieldsUseCase;
use App\Application\Contracts\Catalog\CustomFieldRepositoryInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Application\Contracts\Shopwired\BrandWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\BrandWebhookParserInterface;
use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\CategoryWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\CategoryWebhookParserInterface;
use App\Application\Contracts\Shopwired\ConnectivityClientInterface;
use App\Application\Contracts\Shopwired\CustomerClientInterface;
use App\Application\Contracts\Shopwired\CustomerFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\CustomerRepositoryInterface;
use App\Application\Contracts\Shopwired\CustomerWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\CustomerWebhookParserInterface;
use App\Application\Contracts\Shopwired\CustomFieldClientInterface;
use App\Application\Contracts\Shopwired\CustomFieldDefinitionRepositoryInterface;
use App\Application\Contracts\Shopwired\CustomFieldValueFactoryInterface;
use App\Application\Contracts\Shopwired\FilterGroupClientInterface;
use App\Application\Contracts\Shopwired\FilterGroupRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderStatusSummaryQueryRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\OrderWebhookParserInterface;
use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductIdentifierResolverInterface;
use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\ProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductWebhookEventResolverInterface;
use App\Application\Contracts\Shopwired\ProductWebhookParserInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Application\Contracts\Shopwired\SellingPriceUpdateDispatcherInterface;
use App\Application\Contracts\Shopwired\ShopwiredPassthroughClientInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Contracts\Shopwired\WebhookClientInterface;
use App\Application\Contracts\Shopwired\WebhookIdempotencyServiceInterface;
use App\Application\Shopwired\SaleManagement\Resolvers\ProductSaleStateResolver;
use App\Application\Shopwired\SaleManagement\UseCases\AddProductToSaleUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\ReconcileBulkSaleStateUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\ReconcileProductSaleStateUseCase;
use App\Application\Shopwired\SaleManagement\UseCases\RemoveProductFromSaleUseCase;
use App\Application\Shopwired\UseCases\Webhooks\CreateOrderRefundUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncBrandUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncCategoryUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncCustomerUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncOrderUseCase;
use App\Application\Shopwired\UseCases\Webhooks\SyncProductUseCase;
use App\Application\Shopwired\UseCases\Webhooks\UpdateOrderStatusUseCase;
use App\Application\Shopwired\UseCases\Webhooks\UpdateProductStockUseCase;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Catalog\Brand\Mappers\BrandViewAssembler;
use App\Infrastructure\Catalog\Category\Mappers\CategoryViewAssembler;
use App\Infrastructure\Catalog\CustomFields\Repositories\EloquentCustomFieldRepository;
use App\Infrastructure\Catalog\Order\Mappers\OrderViewAssembler;
use App\Infrastructure\Catalog\Product\Mappers\ProductModelMapper;
use App\Infrastructure\Catalog\Product\Mappers\ProductVariationModelMapper;
use App\Infrastructure\Catalog\Product\Mappers\ProductViewAssembler;
use App\Infrastructure\Customer\Mappers\CustomerViewAssembler;
use App\Infrastructure\Shopwired\Clients\BasicProductUpdateClient;
use App\Infrastructure\Shopwired\Clients\BrandUpdateClient;
use App\Infrastructure\Shopwired\Clients\CategoryUpdateClient;
use App\Infrastructure\Shopwired\Clients\CustomerFieldUpdateClient;
use App\Infrastructure\Shopwired\Clients\ProductClient;
use App\Infrastructure\Shopwired\Clients\ProductFieldUpdateClient;
use App\Infrastructure\Shopwired\Clients\ProductImageClient;
use App\Infrastructure\Shopwired\Clients\ProductUpdateClient;
use App\Infrastructure\Shopwired\CustomFields\UnknownCustomFieldReporter;
use App\Infrastructure\Shopwired\Dispatchers\QueuedSaleReconciliationDispatcher;
use App\Infrastructure\Shopwired\Dispatchers\QueuedSellingPriceUpdateDispatcher;
use App\Infrastructure\Shopwired\Dispatchers\QueuedShopwiredSyncDispatcher;
use App\Infrastructure\Shopwired\Factories\CustomFieldFactory;
use App\Infrastructure\Shopwired\Factories\CustomFieldValueFactory;
use App\Infrastructure\Shopwired\Factories\ProductDomainFactory;
use App\Infrastructure\Shopwired\Factories\ProductFilterFactory;
use App\Infrastructure\Shopwired\Filters\UnknownFilterGroupReporter;
use App\Infrastructure\Shopwired\Parsers\ShopwiredBrandWebhookParser;
use App\Infrastructure\Shopwired\Parsers\ShopwiredCategoryWebhookParser;
use App\Infrastructure\Shopwired\Parsers\ShopwiredCustomerWebhookParser;
use App\Infrastructure\Shopwired\Parsers\ShopwiredOrderWebhookParser;
use App\Infrastructure\Shopwired\Parsers\ShopwiredProductWebhookParser;
use App\Infrastructure\Shopwired\Repositories\EloquentBrandRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentCategoryRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentCustomerRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentCustomFieldDefinitionRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentFilterGroupRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentOrderRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentProductRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentSaleSettingsRepository;
use App\Infrastructure\Shopwired\Repositories\OrderStatusSummaryQueryRepository;
use App\Infrastructure\Shopwired\Resolvers\ShopwiredBrandWebhookEventResolver;
use App\Infrastructure\Shopwired\Resolvers\ShopwiredCategoryWebhookEventResolver;
use App\Infrastructure\Shopwired\Resolvers\ShopwiredCustomerWebhookEventResolver;
use App\Infrastructure\Shopwired\Resolvers\ShopwiredOrderWebhookEventResolver;
use App\Infrastructure\Shopwired\Resolvers\ShopwiredProductWebhookEventResolver;
use App\Infrastructure\Shopwired\Services\EloquentWebhookIdempotencyService;
use App\Infrastructure\Shopwired\Services\ProductIdentifierResolver;
use App\Infrastructure\Shopwired\ShopwiredClientFactory;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Override;

final class ShopwiredServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->singleton(ShopwiredClientFactory::class);
        $this->registerClients();
        $this->registerRepositories();
        $this->registerRequestScopedFactories();
        $this->registerDispatchers();
        $this->registerWebhookServices();
        $this->registerWebhookBindings();
        $this->registerSaleManagementBindings();
    }

    private function registerClients(): void
    {
        $this->registerSingletonClients();
        $this->registerScopedReadClient();
        $this->registerScopedWriteClients();
        $this->registerUpdateClients();
        $this->registerProductImageClient();
    }

    private function registerProductImageClient(): void
    {
        $this->app->singleton(ProductImageClientInterface::class, static fn(Application $app): ProductImageClientInterface => new ProductImageClient($app->make(ShopwiredClientFactory::class)->getTransport($app->make(TransientLogThrottle::class))));
    }

    private function registerSingletonClients(): void
    {
        $this->app->singleton(ConnectivityClientInterface::class, static fn(Application $app): ConnectivityClientInterface => $app->make(ShopwiredClientFactory::class)->createConnectivityClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(BrandClientInterface::class, static fn(Application $app): BrandClientInterface => $app->make(ShopwiredClientFactory::class)->createBrandClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(CategoryClientInterface::class, static fn(Application $app): CategoryClientInterface => $app->make(ShopwiredClientFactory::class)->createCategoryClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(CustomFieldClientInterface::class, static fn(Application $app): CustomFieldClientInterface => $app->make(ShopwiredClientFactory::class)->createCustomFieldClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(FilterGroupClientInterface::class, static fn(Application $app): FilterGroupClientInterface => $app->make(ShopwiredClientFactory::class)->createFilterGroupClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(CustomerClientInterface::class, static fn(Application $app): CustomerClientInterface => $app->make(ShopwiredClientFactory::class)->createCustomerClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(OrderClientInterface::class, static fn(Application $app): OrderClientInterface => $app->make(ShopwiredClientFactory::class)->createOrderClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(StockClientInterface::class, static fn(Application $app): StockClientInterface => $app->make(ShopwiredClientFactory::class)->createStockClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(PriceUpdateClientInterface::class, static fn(Application $app): PriceUpdateClientInterface => $app->make(ShopwiredClientFactory::class)->createPriceUpdateClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(WebhookClientInterface::class, static fn(Application $app): WebhookClientInterface => $app->make(ShopwiredClientFactory::class)->createWebhookClient($app->make(TransientLogThrottle::class)));
        $this->app->singleton(ShopwiredPassthroughClientInterface::class, static fn(Application $app): ShopwiredPassthroughClientInterface => $app->make(ShopwiredClientFactory::class)->createPassthroughClient());
    }

    private function registerScopedReadClient(): void
    {
        $this->app->scoped(
            ProductClientInterface::class,
            static fn(Application $app): ProductClientInterface => new ProductClient(
                $app->make(ShopwiredClientFactory::class)->getTransport($app->make(TransientLogThrottle::class)),
                $app->make(ProductDomainFactory::class),
            ),
        );
    }

    private function registerScopedWriteClients(): void
    {
        $this->app->scoped(
            ProductUpdateClientInterface::class,
            static fn(Application $app): ProductUpdateClientInterface => new ProductUpdateClient(
                $app->make(ShopwiredClientFactory::class)->getTransport($app->make(TransientLogThrottle::class)),
                $app->make(ProductClientInterface::class),
            ),
        );
        $this->app->scoped(
            BasicProductUpdateClientInterface::class,
            static fn(Application $app): BasicProductUpdateClientInterface => new BasicProductUpdateClient(
                $app->make(ShopwiredClientFactory::class)->getTransport($app->make(TransientLogThrottle::class)),
                $app->make(ProductRepositoryInterface::class),
            ),
        );
    }

    private function registerUpdateClients(): void
    {
        $this->app->singleton(ProductFieldUpdateClientInterface::class, static fn(Application $app): ProductFieldUpdateClientInterface => new ProductFieldUpdateClient($app->make(ShopwiredClientFactory::class)->getTransport($app->make(TransientLogThrottle::class))));
        $this->app->singleton(CustomerFieldUpdateClientInterface::class, static fn(Application $app): CustomerFieldUpdateClientInterface => new CustomerFieldUpdateClient($app->make(ShopwiredClientFactory::class)->getTransport($app->make(TransientLogThrottle::class))));

        $this->app->singleton(
            CategoryUpdateClientInterface::class,
            static fn(Application $app): CategoryUpdateClientInterface => new CategoryUpdateClient(
                $app->make(ShopwiredClientFactory::class)->getTransport($app->make(TransientLogThrottle::class)),
                $app->make(CategoryClientInterface::class),
            ),
        );

        $this->app->singleton(
            BrandUpdateClientInterface::class,
            static fn(Application $app): BrandUpdateClientInterface => new BrandUpdateClient(
                $app->make(ShopwiredClientFactory::class)->getTransport($app->make(TransientLogThrottle::class)),
                $app->make(BrandClientInterface::class),
            ),
        );
    }

    private function registerRepositories(): void
    {
        $this->app->singleton(OrderRepositoryInterface::class, EloquentOrderRepository::class);
        $this->app->singleton(OrderStatusSummaryQueryRepositoryInterface::class, OrderStatusSummaryQueryRepository::class);
        $this->app->singleton(CustomerRepositoryInterface::class, EloquentCustomerRepository::class);
        $this->app->singleton(CustomFieldRepositoryInterface::class, EloquentCustomFieldRepository::class);
        $this->app->singleton(CustomFieldDefinitionRepositoryInterface::class, EloquentCustomFieldDefinitionRepository::class);
        $this->app->singleton(FilterGroupRepositoryInterface::class, EloquentFilterGroupRepository::class);
        $this->app->singleton(ProductIdentifierResolverInterface::class, ProductIdentifierResolver::class);
        $this->app->singleton(SaleSettingsRepositoryInterface::class, EloquentSaleSettingsRepository::class);
        $this->registerRepositoriesHoldingRequestScopedAssemblers();
    }

    private function registerRepositoriesHoldingRequestScopedAssemblers(): void
    {
        $this->app->scoped(CategoryRepositoryInterface::class, EloquentCategoryRepository::class);
        $this->app->scoped(BrandRepositoryInterface::class, EloquentBrandRepository::class);
        $this->app->scoped(ProductRepositoryInterface::class, EloquentProductRepository::class);
    }

    private function registerRequestScopedFactories(): void
    {
        $this->app->scoped(ProductDomainFactory::class);
        $this->app->scoped(UnknownCustomFieldReporter::class);
        $this->registerCustomFieldValueFactories();
        $this->registerCustomFieldFactories();
        $this->app->scoped(UnknownFilterGroupReporter::class);
        $this->app->scoped(ProductFilterFactory::class);
        $this->app->scoped(ProductVariationModelMapper::class);
        $this->app->scoped(ProductModelMapper::class);
        $this->app->scoped(ProductViewAssembler::class);
        $this->app->scoped(CategoryViewAssembler::class);
        $this->app->scoped(BrandViewAssembler::class);
        $this->app->scoped(OrderViewAssembler::class);
        $this->app->scoped(CustomerViewAssembler::class);
    }

    private function registerCustomFieldValueFactories(): void
    {
        $this->app->when(UpdateProductCustomFieldsUseCase::class)
            ->needs(CustomFieldValueFactoryInterface::class)
            ->give(static fn(Application $app): CustomFieldValueFactory => new CustomFieldValueFactory(
                $app->make(CustomFieldRepositoryInterface::class),
                CustomFieldItemType::Product,
            ));
        $this->app->when(UpdateCategoryCustomFieldsUseCase::class)
            ->needs(CustomFieldValueFactoryInterface::class)
            ->give(static fn(Application $app): CustomFieldValueFactory => new CustomFieldValueFactory(
                $app->make(CustomFieldRepositoryInterface::class),
                CustomFieldItemType::Category,
            ));
        $this->app->when(UpdateBrandCustomFieldsUseCase::class)
            ->needs(CustomFieldValueFactoryInterface::class)
            ->give(static fn(Application $app): CustomFieldValueFactory => new CustomFieldValueFactory(
                $app->make(CustomFieldRepositoryInterface::class),
                CustomFieldItemType::Brand,
            ));
    }

    private function registerCustomFieldFactories(): void
    {
        $this->bindCustomFieldFactoryFor([ProductModelMapper::class, ProductViewAssembler::class], CustomFieldItemType::Product);
        $this->bindCustomFieldFactoryFor(CategoryViewAssembler::class, CustomFieldItemType::Category);
        $this->bindCustomFieldFactoryFor(BrandViewAssembler::class, CustomFieldItemType::Brand);
    }

    /**
     * @param class-string|list<class-string> $consumers
     */
    private function bindCustomFieldFactoryFor(string|array $consumers, CustomFieldItemType $itemType): void
    {
        $this->app->when($consumers)
            ->needs(CustomFieldFactory::class)
            ->give(static fn(Application $app): CustomFieldFactory => new CustomFieldFactory(
                $app->make(CustomFieldRepositoryInterface::class),
                $itemType,
                $app->make(UnknownCustomFieldReporter::class),
            ));
    }

    private function registerWebhookServices(): void
    {
        $this->app->singleton(OrderWebhookEventResolverInterface::class, ShopwiredOrderWebhookEventResolver::class);
        $this->app->singleton(ProductWebhookEventResolverInterface::class, ShopwiredProductWebhookEventResolver::class);
        $this->app->singleton(CustomerWebhookEventResolverInterface::class, ShopwiredCustomerWebhookEventResolver::class);
        $this->app->singleton(CategoryWebhookEventResolverInterface::class, ShopwiredCategoryWebhookEventResolver::class);
        $this->app->singleton(BrandWebhookEventResolverInterface::class, ShopwiredBrandWebhookEventResolver::class);

        $this->app->singleton(OrderWebhookParserInterface::class, ShopwiredOrderWebhookParser::class);
        $this->app->singleton(CustomerWebhookParserInterface::class, ShopwiredCustomerWebhookParser::class);
        $this->app->singleton(CategoryWebhookParserInterface::class, ShopwiredCategoryWebhookParser::class);
        $this->app->singleton(BrandWebhookParserInterface::class, ShopwiredBrandWebhookParser::class);
        $this->app->scoped(ProductWebhookParserInterface::class, ShopwiredProductWebhookParser::class);

        $this->app->singleton(WebhookIdempotencyServiceInterface::class, EloquentWebhookIdempotencyService::class);
    }

    private function registerDispatchers(): void
    {
        $this->app->singleton(ShopwiredSyncDispatcherInterface::class, QueuedShopwiredSyncDispatcher::class);
        $this->app->singleton(SaleReconciliationDispatcherInterface::class, QueuedSaleReconciliationDispatcher::class);
        $this->app->singleton(SellingPriceUpdateDispatcherInterface::class, QueuedSellingPriceUpdateDispatcher::class);
    }

    private function registerSaleManagementBindings(): void
    {
        $this->app->when([
            ReconcileProductSaleStateUseCase::class,
            ReconcileBulkSaleStateUseCase::class,
            ProductSaleStateResolver::class,
            AddProductToSaleUseCase::class,
            RemoveProductFromSaleUseCase::class,
        ])->needs('$saleCategoryId')
            ->give(static fn(): int => self::resolveNumericConfig(
                'shopwired.sale_category_id',
            ));
    }

    private function registerWebhookBindings(): void
    {
        $this->app->when([
            SyncProductUseCase::class,
            SyncOrderUseCase::class,
            SyncCustomerUseCase::class,
            SyncCategoryUseCase::class,
            SyncBrandUseCase::class,
            UpdateProductStockUseCase::class,
            UpdateOrderStatusUseCase::class,
            CreateOrderRefundUseCase::class,
        ])->needs('$webhookStalenessHours')
            ->give(static fn(): int => self::resolveNumericConfig(
                'shopwired.webhook_staleness_hours',
            ));
    }

    private static function resolveNumericConfig(string $key): int
    {
        $value = \config($key);

        if (! \is_numeric($value)) {
            throw new InvalidConfigurationException($key, "{$key} must be a numeric value");
        }

        return (int) $value;
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            ShopwiredClientFactory::class,
            BasicProductUpdateClientInterface::class,
            BrandClientInterface::class,
            BrandRepositoryInterface::class,
            BrandUpdateClientInterface::class,
            BrandViewAssembler::class,
            BrandWebhookEventResolverInterface::class,
            BrandWebhookParserInterface::class,
            CategoryClientInterface::class,
            CategoryRepositoryInterface::class,
            CategoryUpdateClientInterface::class,
            CategoryViewAssembler::class,
            CategoryWebhookEventResolverInterface::class,
            CategoryWebhookParserInterface::class,
            ConnectivityClientInterface::class,
            CustomFieldClientInterface::class,
            CustomFieldDefinitionRepositoryInterface::class,
            CustomFieldRepositoryInterface::class,
            CustomerClientInterface::class,
            CustomerFieldUpdateClientInterface::class,
            CustomerRepositoryInterface::class,
            CustomerViewAssembler::class,
            CustomerWebhookEventResolverInterface::class,
            CustomerWebhookParserInterface::class,
            FilterGroupClientInterface::class,
            FilterGroupRepositoryInterface::class,
            OrderClientInterface::class,
            OrderRepositoryInterface::class,
            OrderStatusSummaryQueryRepositoryInterface::class,
            OrderViewAssembler::class,
            OrderWebhookEventResolverInterface::class,
            OrderWebhookParserInterface::class,
            ProductClientInterface::class,
            CustomFieldValueFactoryInterface::class,
            ProductFieldUpdateClientInterface::class,
            ProductDomainFactory::class,
            ProductFilterFactory::class,
            PriceUpdateClientInterface::class,
            ProductIdentifierResolverInterface::class,
            ProductImageClientInterface::class,
            ProductModelMapper::class,
            ProductRepositoryInterface::class,
            ProductVariationModelMapper::class,
            ProductViewAssembler::class,
            ProductUpdateClientInterface::class,
            ProductWebhookEventResolverInterface::class,
            ProductWebhookParserInterface::class,
            SaleReconciliationDispatcherInterface::class,
            SaleSettingsRepositoryInterface::class,
            SellingPriceUpdateDispatcherInterface::class,
            ShopwiredSyncDispatcherInterface::class,
            ShopwiredPassthroughClientInterface::class,
            StockClientInterface::class,
            UnknownCustomFieldReporter::class,
            UnknownFilterGroupReporter::class,
            WebhookClientInterface::class,
            WebhookIdempotencyServiceInterface::class,
        ];
    }
}
