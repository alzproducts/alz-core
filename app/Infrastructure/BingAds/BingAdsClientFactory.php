<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Application\Contracts\BingAdsClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Support\TransientLogThrottle;
use GuzzleHttp\Client;
use GuzzleHttp\RequestOptions;
use Illuminate\Contracts\Redis\Factory as RedisFactory;

final class BingAdsClientFactory
{
    private const int REST_TIMEOUT_SECONDS = 60;

    /**
     * @throws UnexpectedApiResultException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public static function create(
        BingAdsSessionManager $sessionManager,
        TransientLogThrottle $logThrottle,
        RedisFactory $redis,
    ): BingAdsClientInterface {
        $config = self::createConfig();
        $rest = self::createRestTransport($sessionManager, $config, $logThrottle);

        $account = new BingAdsAccountClient($rest, $config->accountId);
        $account->requirePounds();

        return new BingAdsClient(
            $account,
            new BingAdsReportingTransport($rest, $config, $logThrottle),
            new BingAdsReportRateLimiter($redis),
            $config->accountId,
        );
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
            new BingAdsReportingTransport(self::createRestTransport($sessionManager, $config, $logThrottle), $config, $logThrottle),
            new BingAdsReportRateLimiter($redis),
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

    private static function createRestTransport(BingAdsSessionManager $sessionManager, BingAdsConfig $config, TransientLogThrottle $logThrottle): BingAdsRestTransport
    {
        $http = new Client([
            RequestOptions::TIMEOUT => self::REST_TIMEOUT_SECONDS,
            RequestOptions::ALLOW_REDIRECTS => ['protocols' => ['https']],
        ]);

        return new BingAdsRestTransport($sessionManager, $config, $logThrottle, $http);
    }
}
