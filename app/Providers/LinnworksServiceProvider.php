<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\Catalog\CostPriceChangeLogRepositoryInterface;
use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Contracts\Linnworks\ChannelSkuLinkRepositoryInterface;
use App\Application\Contracts\Linnworks\CompositeDefinitionRepositoryInterface;
use App\Application\Contracts\Linnworks\ConnectivityClientInterface;
use App\Application\Contracts\Linnworks\CostPriceUpdateDispatcherInterface;
use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryFieldUpdateClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Linnworks\LinnworksBackfillDispatcherInterface;
use App\Application\Contracts\Linnworks\LinnworksOrderRepositoryInterface;
use App\Application\Contracts\Linnworks\LinnworksSyncDispatcherInterface;
use App\Application\Contracts\Linnworks\OrderClientInterface;
use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Contracts\Linnworks\OrderRefundHeaderRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderRefundRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderRelationRepositoryInterface;
use App\Application\Contracts\Linnworks\OrderReturnRepositoryInterface;
use App\Application\Contracts\Linnworks\PurchaseDashboardsClientInterface;
use App\Application\Contracts\Linnworks\PurchaseOrderBackfillDispatcherInterface;
use App\Application\Contracts\Linnworks\PurchaseOrderClientInterface;
use App\Application\Contracts\Linnworks\PurchaseOrderSyncRepositoryInterface;
use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Contracts\Linnworks\StockItemRepositoryInterface;
use App\Application\Contracts\Linnworks\StockItemSupplierRepositoryInterface;
use App\Application\Contracts\Linnworks\SupplierRepositoryInterface;
use App\Application\Contracts\LockableCacheInterface;
use App\Infrastructure\Catalog\Repositories\EloquentCostPriceChangeLogRepository;
use App\Infrastructure\Customer\CustomerKeyHasher;
use App\Infrastructure\Linnworks\Dispatchers\QueuedCostPriceUpdateDispatcher;
use App\Infrastructure\Linnworks\Dispatchers\QueuedLinnworksBackfillDispatcher;
use App\Infrastructure\Linnworks\Dispatchers\QueuedLinnworksSyncDispatcher;
use App\Infrastructure\Linnworks\Dispatchers\QueuedPurchaseOrderBackfillDispatcher;
use App\Infrastructure\Linnworks\LinnworksClientFactory;
use App\Infrastructure\Linnworks\LinnworksConfig;
use App\Infrastructure\Linnworks\LinnworksSessionManager;
use App\Infrastructure\Linnworks\Repositories\EloquentChannelSkuLinkRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentCompositeDefinitionRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentLinnworksOrderRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRefundHeaderRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRefundRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRelationRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderReturnRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentPurchaseOrderSyncRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentStockItemRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentStockItemSupplierRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentSupplierRepository;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Override;

final class LinnworksServiceProvider extends ServiceProvider implements DeferrableProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->singleton(LinnworksClientFactory::class);
        $this->registerSessionManager();
        $this->registerStockClients();
        $this->registerInventoryClients();
        $this->registerOrderClients();
        $this->registerPurchaseOrderClients();
        $this->registerStockRepositories();
        $this->registerCostPriceChangeLogRepository();
        $this->registerSupplierRepository();
        $this->registerOrderRepositories();
        $this->registerOrderRelationRepository();
        $this->registerOrderRefundAndReturnRepositories();
        $this->registerOrderRefundHeaderRepository();
        $this->registerDispatchers();
    }

    private function registerSessionManager(): void
    {
        $this->app->singleton(
            LinnworksSessionManager::class,
            static fn(Container $app): LinnworksSessionManager => new LinnworksSessionManager(
                self::createConfig(),
                $app->make(LockableCacheInterface::class),
            ),
        );
    }

    private function registerStockClients(): void
    {
        $this->app->singleton(
            ConnectivityClientInterface::class,
            static fn(Container $app): ConnectivityClientInterface => $app->make(LinnworksClientFactory::class)->createConnectivityClient(),
        );
        $this->app->singleton(
            StockDashboardsClientInterface::class,
            static fn(Container $app): StockDashboardsClientInterface => $app->make(LinnworksClientFactory::class)->createStockDashboardsClient($app->make(TransientLogThrottle::class)),
        );
    }

    private function registerInventoryClients(): void
    {
        $this->app->singleton(
            InventoryClientInterface::class,
            static fn(Container $app): InventoryClientInterface => $app->make(LinnworksClientFactory::class)->createInventoryClient($app->make(TransientLogThrottle::class)),
        );
        $this->app->singleton(
            InventoryUpdateClientInterface::class,
            static fn(Container $app): InventoryUpdateClientInterface => $app->make(LinnworksClientFactory::class)->createInventoryUpdateClient($app->make(TransientLogThrottle::class)),
        );
        $this->app->singleton(
            InventoryFieldUpdateClientInterface::class,
            static fn(Container $app): InventoryFieldUpdateClientInterface => $app->make(LinnworksClientFactory::class)->createInventoryFieldUpdateClient($app->make(TransientLogThrottle::class)),
        );
    }

    private function registerOrderClients(): void
    {
        $this->app->singleton(
            OrderDashboardsClientInterface::class,
            static fn(Container $app): OrderDashboardsClientInterface => $app->make(LinnworksClientFactory::class)->createOrderDashboardsClient($app->make(TransientLogThrottle::class)),
        );
        $this->app->singleton(
            OrderClientInterface::class,
            static fn(Container $app): OrderClientInterface => $app->make(LinnworksClientFactory::class)->createOrderClient($app->make(TransientLogThrottle::class)),
        );
    }

    private function registerPurchaseOrderClients(): void
    {
        $this->app->singleton(
            PurchaseOrderClientInterface::class,
            static fn(Container $app): PurchaseOrderClientInterface => $app->make(LinnworksClientFactory::class)->createPurchaseOrderClient($app->make(TransientLogThrottle::class)),
        );
        $this->app->singleton(
            PurchaseDashboardsClientInterface::class,
            static fn(Container $app): PurchaseDashboardsClientInterface => $app->make(LinnworksClientFactory::class)->createPurchaseDashboardsClient($app->make(TransientLogThrottle::class)),
        );
    }

    private function registerStockRepositories(): void
    {
        $this->app->singleton(StockItemRepositoryInterface::class, EloquentStockItemRepository::class);
        $this->app->singleton(StockItemSupplierRepositoryInterface::class, EloquentStockItemSupplierRepository::class);
        $this->app->singleton(ChannelSkuLinkRepositoryInterface::class, EloquentChannelSkuLinkRepository::class);
        $this->app->singleton(CompositeDefinitionRepositoryInterface::class, EloquentCompositeDefinitionRepository::class);
    }

    private function registerCostPriceChangeLogRepository(): void
    {
        $this->app->singleton(
            CostPriceChangeLogRepositoryInterface::class,
            static fn(Container $app): CostPriceChangeLogRepositoryInterface => new EloquentCostPriceChangeLogRepository(
                $app->make(EloquentGateway::class),
            ),
        );
    }

    private function registerSupplierRepository(): void
    {
        $this->app->singleton(
            SupplierRepositoryInterface::class,
            static fn(Container $app): SupplierRepositoryInterface => new EloquentSupplierRepository(
                $app->make(DatabaseGatewayInterface::class),
                $app->make(EloquentGateway::class),
            ),
        );
    }

    private function registerOrderRelationRepository(): void
    {
        $this->app->singleton(
            OrderRelationRepositoryInterface::class,
            static fn(Container $app): OrderRelationRepositoryInterface => new EloquentOrderRelationRepository(
                $app->make(DatabaseGatewayInterface::class),
                $app->make(EloquentGateway::class),
            ),
        );
    }

    private function registerOrderRefundAndReturnRepositories(): void
    {
        $this->app->singleton(
            OrderRefundRepositoryInterface::class,
            static fn(Container $app): OrderRefundRepositoryInterface => new EloquentOrderRefundRepository(
                $app->make(DatabaseGatewayInterface::class),
                $app->make(EloquentGateway::class),
            ),
        );
        $this->app->singleton(
            OrderReturnRepositoryInterface::class,
            static fn(Container $app): OrderReturnRepositoryInterface => new EloquentOrderReturnRepository(
                $app->make(DatabaseGatewayInterface::class),
                $app->make(EloquentGateway::class),
            ),
        );
    }

    private function registerOrderRefundHeaderRepository(): void
    {
        $this->app->singleton(
            OrderRefundHeaderRepositoryInterface::class,
            static fn(Container $app): OrderRefundHeaderRepositoryInterface => new EloquentOrderRefundHeaderRepository(
                $app->make(DatabaseGatewayInterface::class),
                $app->make(EloquentGateway::class),
            ),
        );
    }

    private function registerOrderRepositories(): void
    {
        $this->app->singleton(
            LinnworksOrderRepositoryInterface::class,
            static fn(Container $app): LinnworksOrderRepositoryInterface => new EloquentLinnworksOrderRepository(
                $app->make(DatabaseGatewayInterface::class),
                $app->make(EloquentGateway::class),
                $app->make(CustomerKeyHasher::class),
            ),
        );

        $this->app->singleton(
            PurchaseOrderSyncRepositoryInterface::class,
            static fn(Container $app): PurchaseOrderSyncRepositoryInterface => new EloquentPurchaseOrderSyncRepository(
                $app->make(DatabaseGatewayInterface::class),
                $app->make(EloquentGateway::class),
            ),
        );
    }

    private function registerDispatchers(): void
    {
        $this->app->singleton(LinnworksSyncDispatcherInterface::class, QueuedLinnworksSyncDispatcher::class);
        $this->app->singleton(LinnworksBackfillDispatcherInterface::class, QueuedLinnworksBackfillDispatcher::class);
        $this->app->singleton(PurchaseOrderBackfillDispatcherInterface::class, QueuedPurchaseOrderBackfillDispatcher::class);
        $this->app->singleton(CostPriceUpdateDispatcherInterface::class, QueuedCostPriceUpdateDispatcher::class);
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            LinnworksClientFactory::class,
            ChannelSkuLinkRepositoryInterface::class,
            CompositeDefinitionRepositoryInterface::class,
            ConnectivityClientInterface::class,
            CostPriceChangeLogRepositoryInterface::class,
            CostPriceUpdateDispatcherInterface::class,
            InventoryClientInterface::class,
            InventoryFieldUpdateClientInterface::class,
            InventoryUpdateClientInterface::class,
            LinnworksOrderRepositoryInterface::class,
            LinnworksBackfillDispatcherInterface::class,
            LinnworksSyncDispatcherInterface::class,
            LinnworksSessionManager::class,
            OrderClientInterface::class,
            OrderDashboardsClientInterface::class,
            OrderRefundHeaderRepositoryInterface::class,
            OrderRefundRepositoryInterface::class,
            OrderRelationRepositoryInterface::class,
            OrderReturnRepositoryInterface::class,
            PurchaseOrderBackfillDispatcherInterface::class,
            PurchaseDashboardsClientInterface::class,
            PurchaseOrderClientInterface::class,
            PurchaseOrderSyncRepositoryInterface::class,
            StockDashboardsClientInterface::class,
            StockItemRepositoryInterface::class,
            StockItemSupplierRepositoryInterface::class,
            SupplierRepositoryInterface::class,
        ];
    }

    private static function createConfig(): LinnworksConfig
    {
        return new LinnworksConfig(
            applicationId: Config::string('linnworks.application_id', ''),
            applicationSecret: Config::string('linnworks.application_secret', ''),
            installationToken: Config::string('linnworks.installation_token', ''),
            timeout: Config::integer('linnworks.timeout', 30),
            cacheTtlBuffer: Config::integer('linnworks.cache_ttl_buffer', 300),
            authUrl: Config::string('linnworks.auth_url', ''),
        );
    }
}
