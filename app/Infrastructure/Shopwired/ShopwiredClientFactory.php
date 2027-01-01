<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Application\Contracts\OrderRefund\ShopwiredRefundClientInterface;
use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Application\Contracts\Shopwired\ConnectivityClientInterface;
use App\Application\Contracts\Shopwired\CustomerClientInterface;
use App\Application\Contracts\Shopwired\CustomFieldClientInterface;
use App\Application\Contracts\Shopwired\FilterGroupClientInterface;
use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Contracts\Shopwired\ShopwiredPassthroughClientInterface;
use App\Application\Contracts\Shopwired\StockClientInterface;
use App\Application\Contracts\Shopwired\WebhookClientInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Shopwired\Clients\BrandClient;
use App\Infrastructure\Shopwired\Clients\CategoryClient;
use App\Infrastructure\Shopwired\Clients\CustomerClient;
use App\Infrastructure\Shopwired\Clients\CustomFieldClient;
use App\Infrastructure\Shopwired\Clients\FilterGroupClient;
use App\Infrastructure\Shopwired\Clients\OrderClient;
use App\Infrastructure\Shopwired\Clients\PriceUpdateClient;
use App\Infrastructure\Shopwired\Clients\RefundClient;
use App\Infrastructure\Shopwired\Clients\ShopwiredPassthroughClient;
use App\Infrastructure\Shopwired\Clients\StockClient;
use App\Infrastructure\Shopwired\Clients\WebhookClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Enums\ShopwiredLogLevel;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Support\Facades\Config;

final class ShopwiredClientFactory
{
    private ?ShopwiredTransportInterface $transport = null;

    public function __construct(private readonly ShopwiredRateLimiter $limiter) {}

    public function createConnectivityClient(TransientLogThrottle $logThrottle): ConnectivityClientInterface
    {
        return new ShopwiredClient($this->getTransport($logThrottle));
    }

    public function createBrandClient(TransientLogThrottle $logThrottle): BrandClientInterface
    {
        return new BrandClient($this->getTransport($logThrottle));
    }

    public function createCategoryClient(TransientLogThrottle $logThrottle): CategoryClientInterface
    {
        return new CategoryClient($this->getTransport($logThrottle));
    }

    public function createCustomFieldClient(TransientLogThrottle $logThrottle): CustomFieldClientInterface
    {
        return new CustomFieldClient($this->getTransport($logThrottle));
    }

    public function createFilterGroupClient(TransientLogThrottle $logThrottle): FilterGroupClientInterface
    {
        return new FilterGroupClient($this->getTransport($logThrottle));
    }

    public function createCustomerClient(TransientLogThrottle $logThrottle): CustomerClientInterface
    {
        return new CustomerClient($this->getTransport($logThrottle));
    }

    public function createOrderClient(TransientLogThrottle $logThrottle): OrderClientInterface
    {
        return new OrderClient($this->getTransport($logThrottle));
    }

    public function createRefundClient(TransientLogThrottle $logThrottle): ShopwiredRefundClientInterface
    {
        return new RefundClient($this->getTransport($logThrottle), $this->createOrderClient($logThrottle));
    }

    public function createStockClient(TransientLogThrottle $logThrottle): StockClientInterface
    {
        return new StockClient($this->getTransport($logThrottle));
    }

    public function createPriceUpdateClient(TransientLogThrottle $logThrottle): PriceUpdateClientInterface
    {
        return new PriceUpdateClient($this->getTransport($logThrottle));
    }

    public function createWebhookClient(TransientLogThrottle $logThrottle): WebhookClientInterface
    {
        return new WebhookClient($this->getTransport($logThrottle));
    }

    /**
     * @throws InvalidConfigurationException
     */
    public function createPassthroughClient(): ShopwiredPassthroughClientInterface
    {
        return new ShopwiredPassthroughClient($this->createConfig(), $this->limiter);
    }

    public function getTransport(TransientLogThrottle $logThrottle): ShopwiredTransportInterface
    {
        return $this->transport ??= $this->createTransport($logThrottle);
    }

    /**
     * @throws InvalidConfigurationException
     */
    private function createTransport(TransientLogThrottle $logThrottle): ShopwiredTransportInterface
    {
        $baseTransport = new ShopwiredHttpTransport($this->createConfig(), new ShopwiredErrorHandler($logThrottle), $this->limiter, self::traffic());

        $logLevel = \config('shopwired.log_level');

        if (!\is_string($logLevel) || $logLevel === '') {
            return $baseTransport;
        }

        $parsedLogLevel = ShopwiredLogLevel::tryFrom($logLevel);

        if ($parsedLogLevel === null) {
            throw new InvalidConfigurationException(
                'SHOPWIRED_LOG_LEVEL',
                "Invalid value '{$logLevel}'. Must be 'info' or 'debug'.",
            );
        }

        return new LoggingShopwiredTransport($baseTransport, $parsedLogLevel);
    }

    private static function traffic(): ShopwiredTraffic
    {
        return \app()->runningInConsole() ? ShopwiredTraffic::Background : ShopwiredTraffic::Web;
    }

    /**
     * @throws InvalidConfigurationException
     */
    private function createConfig(): ShopwiredConfig
    {
        $baseUrl = \config('shopwired.base_url');

        return new ShopwiredConfig(
            apiKey: $this->requireStringConfig('shopwired.api_key', 'SHOPWIRED_API_KEY'),
            apiSecret: $this->requireStringConfig('shopwired.api_secret', 'SHOPWIRED_API_SECRET'),
            baseUrl: \is_string($baseUrl) && ($baseUrl !== '') ? $baseUrl : ShopwiredConfig::DEFAULT_BASE_URL,
            timeout: Config::integer('shopwired.timeout', 30),
        );
    }

    /**
     * @throws InvalidConfigurationException
     */
    private function requireStringConfig(string $key, string $envVar): string
    {
        $value = \config($key);

        if (!\is_string($value) || ($value === '')) {
            throw new InvalidConfigurationException($envVar);
        }

        return $value;
    }
}
