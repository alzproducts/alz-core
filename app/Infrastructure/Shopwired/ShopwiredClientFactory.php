<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Application\Contracts\Shopwired\ConnectivityClientInterface;
use App\Application\Contracts\Shopwired\CustomerClientInterface;
use App\Application\Contracts\Shopwired\CustomFieldClientInterface;
use App\Application\Contracts\Shopwired\FilterGroupClientInterface;
use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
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
use App\Infrastructure\Shopwired\Clients\StockClient;
use App\Infrastructure\Shopwired\Clients\WebhookClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Enums\ShopwiredLogLevel;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Support\Facades\Config;

final class ShopwiredClientFactory
{
    private static ?ShopwiredTransportInterface $transport = null;

    public static function createConnectivityClient(TransientLogThrottle $logThrottle): ConnectivityClientInterface
    {
        return new ShopwiredClient(self::getTransport($logThrottle));
    }

    public static function createBrandClient(TransientLogThrottle $logThrottle): BrandClientInterface
    {
        return new BrandClient(self::getTransport($logThrottle));
    }

    public static function createCategoryClient(TransientLogThrottle $logThrottle): CategoryClientInterface
    {
        return new CategoryClient(self::getTransport($logThrottle));
    }

    public static function createCustomFieldClient(TransientLogThrottle $logThrottle): CustomFieldClientInterface
    {
        return new CustomFieldClient(self::getTransport($logThrottle));
    }

    public static function createFilterGroupClient(TransientLogThrottle $logThrottle): FilterGroupClientInterface
    {
        return new FilterGroupClient(self::getTransport($logThrottle));
    }

    public static function createCustomerClient(TransientLogThrottle $logThrottle): CustomerClientInterface
    {
        return new CustomerClient(self::getTransport($logThrottle));
    }

    public static function createOrderClient(TransientLogThrottle $logThrottle): OrderClientInterface
    {
        return new OrderClient(self::getTransport($logThrottle));
    }

    public static function createStockClient(TransientLogThrottle $logThrottle): StockClientInterface
    {
        return new StockClient(self::getTransport($logThrottle));
    }

    public static function createPriceUpdateClient(TransientLogThrottle $logThrottle): PriceUpdateClientInterface
    {
        return new PriceUpdateClient(self::getTransport($logThrottle));
    }

    public static function createWebhookClient(TransientLogThrottle $logThrottle): WebhookClientInterface
    {
        return new WebhookClient(self::getTransport($logThrottle));
    }

    public static function getTransport(TransientLogThrottle $logThrottle): ShopwiredTransportInterface
    {
        return self::$transport ??= self::createTransport($logThrottle);
    }

    /**
     * @throws InvalidConfigurationException
     */
    private static function createTransport(TransientLogThrottle $logThrottle): ShopwiredTransportInterface
    {
        $baseTransport = new ShopwiredHttpTransport(self::createConfig(), new ShopwiredErrorHandler($logThrottle));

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

    /**
     * @throws InvalidConfigurationException
     */
    private static function createConfig(): ShopwiredConfig
    {
        $baseUrl = \config('shopwired.base_url');

        return new ShopwiredConfig(
            apiKey: self::requireStringConfig('shopwired.api_key', 'SHOPWIRED_API_KEY'),
            apiSecret: self::requireStringConfig('shopwired.api_secret', 'SHOPWIRED_API_SECRET'),
            baseUrl: \is_string($baseUrl) && ($baseUrl !== '') ? $baseUrl : ShopwiredConfig::DEFAULT_BASE_URL,
            timeout: Config::integer('shopwired.timeout', 30),
        );
    }

    /**
     * @throws InvalidConfigurationException
     */
    private static function requireStringConfig(string $key, string $envVar): string
    {
        $value = \config($key);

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
        self::$transport = null;
    }
}
