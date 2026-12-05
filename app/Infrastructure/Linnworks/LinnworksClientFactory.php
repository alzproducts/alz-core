<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\ConnectivityClientInterface;
use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryFieldUpdateClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Linnworks\OrderClientInterface;
use App\Application\Contracts\Linnworks\PurchaseOrderClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Linnworks\Clients\ConnectivityClient;
use App\Infrastructure\Linnworks\Clients\DashboardsClient;
use App\Infrastructure\Linnworks\Clients\InventoryClient;
use App\Infrastructure\Linnworks\Clients\InventoryFieldUpdateClient;
use App\Infrastructure\Linnworks\Clients\InventoryUpdateClient;
use App\Infrastructure\Linnworks\Clients\OrderClient;
use App\Infrastructure\Linnworks\Clients\OrderDashboardsClient;
use App\Infrastructure\Linnworks\Clients\PurchaseDashboardsClient;
use App\Infrastructure\Linnworks\Clients\PurchaseOrderClient;
use App\Infrastructure\Linnworks\Clients\StockDashboardsClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Enums\LinnworksLogLevel;
use App\Infrastructure\Support\TransientLogThrottle;
use DateMalformedStringException;
use Illuminate\Support\Facades\Config;

final class LinnworksClientFactory
{
    private static ?LinnworksConfig $config = null;

    private static ?LinnworksTransportInterface $transport = null;

    private static ?LinnworksSessionManager $sessionManager = null;

    public static function createConnectivityClient(): ConnectivityClientInterface
    {
        return new ConnectivityClient(self::getSessionManager());
    }

    public static function createInventoryClient(TransientLogThrottle $logThrottle): InventoryClientInterface
    {
        return new InventoryClient(self::getTransport($logThrottle));
    }

    public static function createInventoryUpdateClient(TransientLogThrottle $logThrottle): InventoryUpdateClientInterface
    {
        return new InventoryUpdateClient(
            self::getTransport($logThrottle),
            self::createInventoryClient($logThrottle),
        );
    }

    public static function createInventoryFieldUpdateClient(TransientLogThrottle $logThrottle): InventoryFieldUpdateClientInterface
    {
        return new InventoryFieldUpdateClient(
            self::getTransport($logThrottle),
            self::createInventoryClient($logThrottle),
        );
    }

    /**
     * @internal
     */
    public static function createDashboardsClient(TransientLogThrottle $logThrottle): DashboardsClient
    {
        return new DashboardsClient(self::getTransport($logThrottle));
    }

    public static function createOrderClient(TransientLogThrottle $logThrottle): OrderClientInterface
    {
        return new OrderClient(self::getTransport($logThrottle));
    }

    public static function createOrderDashboardsClient(TransientLogThrottle $logThrottle): OrderDashboardsClient
    {
        return new OrderDashboardsClient(self::createDashboardsClient($logThrottle));
    }

    public static function createPurchaseOrderClient(TransientLogThrottle $logThrottle): PurchaseOrderClientInterface
    {
        return new PurchaseOrderClient(self::getTransport($logThrottle));
    }

    public static function createPurchaseDashboardsClient(TransientLogThrottle $logThrottle): PurchaseDashboardsClient
    {
        return new PurchaseDashboardsClient(self::createDashboardsClient($logThrottle));
    }

    public static function createStockDashboardsClient(TransientLogThrottle $logThrottle): StockDashboardsClient
    {
        return new StockDashboardsClient(self::createDashboardsClient($logThrottle));
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DateMalformedStringException
     */
    public static function getAuthToken(): string
    {
        return self::getSessionManager()->getSession()->token;
    }

    private static function getTransport(TransientLogThrottle $logThrottle): LinnworksTransportInterface
    {
        return self::$transport ??= self::createTransport($logThrottle);
    }

    private static function getConfig(): LinnworksConfig
    {
        return self::$config ??= self::createConfig();
    }

    private static function getSessionManager(): LinnworksSessionManager
    {
        return self::$sessionManager ??= \app(LinnworksSessionManager::class);
    }

    /**
     * @throws InvalidConfigurationException
     */
    private static function createTransport(TransientLogThrottle $logThrottle): LinnworksTransportInterface
    {
        $baseTransport = self::createBaseTransport($logThrottle);
        $logLevel = \config('linnworks.log_level');

        if (!\is_string($logLevel) || $logLevel === '') {
            return $baseTransport;
        }

        $parsedLogLevel = LinnworksLogLevel::tryFrom($logLevel);

        if ($parsedLogLevel === null) {
            throw new InvalidConfigurationException(
                'LINNWORKS_LOG_LEVEL',
                "Invalid value '{$logLevel}'. Must be 'info' or 'debug'.",
            );
        }

        return new LoggingLinnworksTransport($baseTransport, $parsedLogLevel);
    }

    private static function createBaseTransport(TransientLogThrottle $logThrottle): LinnworksHttpTransport
    {
        return new LinnworksHttpTransport(
            self::getConfig(),
            self::getSessionManager(),
            new LinnworksErrorHandler($logThrottle),
        );
    }

    private static function createConfig(): LinnworksConfig
    {
        return new LinnworksConfig(
            applicationId: self::requireStringConfig('linnworks.application_id', 'LINNWORKS_APPLICATION_ID'),
            applicationSecret: self::requireStringConfig('linnworks.application_secret', 'LINNWORKS_APPLICATION_SECRET'),
            installationToken: self::requireStringConfig('linnworks.installation_token', 'LINNWORKS_INSTALLATION_TOKEN'),
            timeout: Config::integer('linnworks.timeout', 30),
            cacheTtlBuffer: Config::integer('linnworks.cache_ttl_buffer', 300),
        );
    }

    /**
     * @throws InvalidConfigurationException
     */
    private static function requireStringConfig(string $configKey, string $envVar): string
    {
        $value = \config($configKey);

        if (!\is_string($value) || ($value === '')) {
            throw new InvalidConfigurationException($envVar);
        }

        return $value;
    }

    /**
     * @internal
     */
    public static function reset(): void
    {
        self::$config = null;
        self::$transport = null;
        self::$sessionManager = null;
    }
}
