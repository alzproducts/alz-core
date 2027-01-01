<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\ConnectivityClientInterface;
use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryFieldUpdateClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Linnworks\OrderClientInterface;
use App\Application\Contracts\Linnworks\PurchaseOrderClientInterface;
use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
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
use App\Infrastructure\Linnworks\Clients\RefundClient;
use App\Infrastructure\Linnworks\Clients\StockDashboardsClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Enums\LinnworksLogLevel;
use App\Infrastructure\Support\TransientLogThrottle;
use DateMalformedStringException;
use Illuminate\Support\Facades\Config;

final class LinnworksClientFactory
{
    private ?LinnworksConfig $config = null;

    private ?LinnworksTransportInterface $transport = null;

    private ?LinnworksSessionManager $sessionManager = null;

    public function createConnectivityClient(): ConnectivityClientInterface
    {
        return new ConnectivityClient($this->getSessionManager());
    }

    public function createInventoryClient(TransientLogThrottle $logThrottle): InventoryClientInterface
    {
        return new InventoryClient($this->getTransport($logThrottle));
    }

    public function createInventoryUpdateClient(TransientLogThrottle $logThrottle): InventoryUpdateClientInterface
    {
        return new InventoryUpdateClient(
            $this->getTransport($logThrottle),
            $this->createInventoryClient($logThrottle),
        );
    }

    public function createInventoryFieldUpdateClient(TransientLogThrottle $logThrottle): InventoryFieldUpdateClientInterface
    {
        return new InventoryFieldUpdateClient(
            $this->getTransport($logThrottle),
            $this->createInventoryClient($logThrottle),
        );
    }

    /**
     * @internal
     */
    public function createDashboardsClient(TransientLogThrottle $logThrottle): DashboardsClient
    {
        return new DashboardsClient($this->getTransport($logThrottle));
    }

    public function createOrderClient(TransientLogThrottle $logThrottle): OrderClientInterface
    {
        return new OrderClient($this->getTransport($logThrottle));
    }

    public function createOrderDashboardsClient(TransientLogThrottle $logThrottle): OrderDashboardsClient
    {
        return new OrderDashboardsClient($this->createDashboardsClient($logThrottle));
    }

    public function createRefundClient(TransientLogThrottle $logThrottle): LinnworksRefundClientInterface
    {
        return new RefundClient($this->getTransport($logThrottle), $this->createDashboardsClient($logThrottle));
    }

    public function createPurchaseOrderClient(TransientLogThrottle $logThrottle): PurchaseOrderClientInterface
    {
        return new PurchaseOrderClient($this->getTransport($logThrottle));
    }

    public function createPurchaseDashboardsClient(TransientLogThrottle $logThrottle): PurchaseDashboardsClient
    {
        return new PurchaseDashboardsClient($this->createDashboardsClient($logThrottle));
    }

    public function createStockDashboardsClient(TransientLogThrottle $logThrottle): StockDashboardsClient
    {
        return new StockDashboardsClient($this->createDashboardsClient($logThrottle));
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws DateMalformedStringException
     */
    public function getAuthToken(): string
    {
        return $this->getSessionManager()->getSession()->token;
    }

    private function getTransport(TransientLogThrottle $logThrottle): LinnworksTransportInterface
    {
        return $this->transport ??= $this->createTransport($logThrottle);
    }

    private function getConfig(): LinnworksConfig
    {
        return $this->config ??= $this->createConfig();
    }

    private function getSessionManager(): LinnworksSessionManager
    {
        return $this->sessionManager ??= \app(LinnworksSessionManager::class);
    }

    /**
     * @throws InvalidConfigurationException
     */
    private function createTransport(TransientLogThrottle $logThrottle): LinnworksTransportInterface
    {
        $baseTransport = $this->createBaseTransport($logThrottle);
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

    private function createBaseTransport(TransientLogThrottle $logThrottle): LinnworksHttpTransport
    {
        return new LinnworksHttpTransport(
            $this->getConfig(),
            $this->getSessionManager(),
            new LinnworksErrorHandler($logThrottle),
        );
    }

    private function createConfig(): LinnworksConfig
    {
        return new LinnworksConfig(
            applicationId: $this->requireStringConfig('linnworks.application_id', 'LINNWORKS_APPLICATION_ID'),
            applicationSecret: $this->requireStringConfig('linnworks.application_secret', 'LINNWORKS_APPLICATION_SECRET'),
            installationToken: $this->requireStringConfig('linnworks.installation_token', 'LINNWORKS_INSTALLATION_TOKEN'),
            timeout: Config::integer('linnworks.timeout', 30),
            cacheTtlBuffer: Config::integer('linnworks.cache_ttl_buffer', 300),
        );
    }

    /**
     * @throws InvalidConfigurationException
     */
    private function requireStringConfig(string $configKey, string $envVar): string
    {
        $value = \config($configKey);

        if (!\is_string($value) || ($value === '')) {
            throw new InvalidConfigurationException($envVar);
        }

        return $value;
    }
}
