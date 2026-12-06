<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\Contracts\BingAdsClientInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\AdSpend\AdApiRateLimiter;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Microsoft\BingAds\V13\CustomerManagement\CurrencyCode;

final class BingAdsClientFactory
{
    /**
     * @throws UnexpectedApiResultException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public static function create(
        BingAdsSessionManager $sessionManager,
        TransientLogThrottle $logThrottle,
    ): BingAdsClientInterface {
        $transport = new BingAdsTransport($sessionManager, self::createConfig(), $logThrottle);

        self::validateCurrency($transport);

        return new BingAdsClient($transport);
    }

    /**
     * @throws InvalidConfigurationException
     */
    public static function createProductSpendClient(
        BingAdsSessionManager $sessionManager,
        TransientLogThrottle $logThrottle,
        RedisFactory $redis,
    ): BingAdsProductSpendClient {
        $config = self::createConfig();

        return new BingAdsProductSpendClient(
            new BingAdsReportingTransport($sessionManager, $config, $logThrottle),
            new AdApiRateLimiter($redis, AdPlatform::Bing, 'Bing Ads REST'),
            $config->accountId,
        );
    }

    public static function createConversionClient(
        BingAdsSessionManager $sessionManager,
        BingAdsConfig $config,
        TransientLogThrottle $logThrottle,
    ): BingAdsConversionClient {
        $transport = new BingAdsConversionTransport($sessionManager, $config, $logThrottle);

        return new BingAdsConversionClient($transport);
    }

    public static function createConversionConfig(): BingAdsConfig
    {
        $goalName = \config('bing-ads.offline_lead_conversion_goal_name');
        if (!\is_string($goalName)) {
            throw new InvalidConfigurationException('BING_ADS_OFFLINE_LEAD_CONVERSION_GOAL_NAME');
        }

        return self::createConfig()->withOfflineLeadConversionGoalName($goalName);
    }

    /**
     * @throws InvalidConfigurationException
     */
    public static function createConfig(): BingAdsConfig
    {
        $clientId = \config('bing-ads.client_id');
        $clientSecret = \config('bing-ads.client_secret');
        $refreshToken = \config('bing-ads.refresh_token');
        $developerToken = \config('bing-ads.developer_token');
        $accountId = \config('bing-ads.account_id');
        $customerId = \config('bing-ads.customer_id');
        $environment = \config('bing-ads.environment', 'Production');
        $pollInterval = \config('bing-ads.report_poll_interval_seconds', 10);
        $pollMaxAttempts = \config('bing-ads.report_poll_max_attempts', 30);

        if (!\is_string($clientId)) {
            throw new InvalidConfigurationException('BING_ADS_CLIENT_ID');
        }
        if (!\is_string($clientSecret)) {
            throw new InvalidConfigurationException('BING_ADS_CLIENT_SECRET');
        }
        if (!\is_string($refreshToken)) {
            throw new InvalidConfigurationException('BING_ADS_REFRESH_TOKEN');
        }
        if (!\is_string($developerToken)) {
            throw new InvalidConfigurationException('BING_ADS_DEVELOPER_TOKEN');
        }
        if (!\is_string($accountId)) {
            throw new InvalidConfigurationException('BING_ADS_ACCOUNT_ID');
        }
        if (!\is_string($customerId)) {
            throw new InvalidConfigurationException('BING_ADS_CUSTOMER_ID');
        }
        if (!\is_string($environment)) {
            throw new InvalidConfigurationException('BING_ADS_ENVIRONMENT', 'BING_ADS_ENVIRONMENT must be a string');
        }
        if (!\is_int($pollInterval)) {
            throw new InvalidConfigurationException('BING_ADS_REPORT_POLL_INTERVAL', 'BING_ADS_REPORT_POLL_INTERVAL must be an integer');
        }
        if (!\is_int($pollMaxAttempts)) {
            throw new InvalidConfigurationException('BING_ADS_REPORT_POLL_MAX_ATTEMPTS', 'BING_ADS_REPORT_POLL_MAX_ATTEMPTS must be an integer');
        }

        return new BingAdsConfig(
            clientId: $clientId,
            clientSecret: $clientSecret,
            refreshToken: $refreshToken,
            developerToken: $developerToken,
            accountId: $accountId,
            customerId: $customerId,
            environment: $environment,
            reportPollIntervalSeconds: $pollInterval,
            reportPollMaxAttempts: $pollMaxAttempts,
        );
    }

    /**
     * Note: SDK PHPDoc says CurrencyCode is a class, but at runtime it's a string.
     *
     * @throws UnexpectedApiResultException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private static function validateCurrency(BingAdsTransport $transport): void
    {
        $account = $transport->getAccount();

        if ($account->CurrencyCode !== CurrencyCode::GBP) {
            throw new UnexpectedApiResultException(
                'Bing Ads',
                \sprintf(
                    'Account currency must be GBP, got %s. Our domain model assumes costs are in British pounds.',
                    $account->CurrencyCode,
                ),
            );
        }
    }
}
