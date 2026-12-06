<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds;

use App\Application\Contracts\Conversion\GoogleAdsConversionProbeInterface;
use App\Application\Contracts\GoogleAdsClientInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\AdSpend\AdApiRateLimiter;
use App\Infrastructure\Support\TransientLogThrottle;
use Google\Ads\GoogleAds\Lib\OAuth2TokenBuilder;
use Google\Ads\GoogleAds\Lib\V25\GoogleAdsClient as SdkGoogleAdsClient;
use Google\Ads\GoogleAds\Lib\V25\GoogleAdsClientBuilder;
use Illuminate\Contracts\Redis\Factory as RedisFactory;

final class GoogleAdsClientFactory
{
    public static function create(TransientLogThrottle $logThrottle): GoogleAdsClientInterface
    {
        $config = self::createConfig();

        return new GoogleAdsClient(self::buildTransport($config, $logThrottle));
    }

    public static function createProductSpendClient(TransientLogThrottle $logThrottle, RedisFactory $redis): GoogleAdsProductSpendClient
    {
        return new GoogleAdsProductSpendClient(
            self::buildTransport(self::createConfig(), $logThrottle),
            new AdApiRateLimiter($redis, AdPlatform::Google, 'Google Ads'),
        );
    }

    public static function createConversionClient(TransientLogThrottle $logThrottle): GoogleAdsConversionClient
    {
        $config = self::createConversionConfig();

        return new GoogleAdsConversionClient(self::buildTransport($config, $logThrottle), $config);
    }

    public static function createConversionProbe(TransientLogThrottle $logThrottle): GoogleAdsConversionProbeInterface
    {
        $config = self::createConversionConfig();

        return new GoogleAdsConversionProbe(self::buildTransport($config, $logThrottle), $config);
    }

    private static function createConfig(): GoogleAdsConfig
    {
        $clientId = \config('google-ads.client_id');
        $clientSecret = \config('google-ads.client_secret');
        $refreshToken = \config('google-ads.refresh_token');
        $developerToken = \config('google-ads.developer_token');
        $customerId = \config('google-ads.customer_id');
        $loginCustomerId = \config('google-ads.login_customer_id');

        if (!\is_string($clientId)) {
            throw new InvalidConfigurationException('GOOGLE_ADS_CLIENT_ID');
        }
        if (!\is_string($clientSecret)) {
            throw new InvalidConfigurationException('GOOGLE_ADS_CLIENT_SECRET');
        }
        if (!\is_string($refreshToken)) {
            throw new InvalidConfigurationException('GOOGLE_ADS_REFRESH_TOKEN');
        }
        if (!\is_string($developerToken)) {
            throw new InvalidConfigurationException('GOOGLE_ADS_DEVELOPER_TOKEN');
        }
        if (!\is_string($customerId)) {
            throw new InvalidConfigurationException('GOOGLE_ADS_CUSTOMER_ID');
        }
        if (($loginCustomerId !== null) && !\is_string($loginCustomerId)) {
            throw new InvalidConfigurationException('GOOGLE_ADS_LOGIN_CUSTOMER_ID', 'GOOGLE_ADS_LOGIN_CUSTOMER_ID must be a string when provided');
        }

        return new GoogleAdsConfig(
            clientId: $clientId,
            clientSecret: $clientSecret,
            refreshToken: $refreshToken,
            developerToken: $developerToken,
            customerId: $customerId,
            loginCustomerId: $loginCustomerId,
        );
    }

    public static function createConversionConfig(): GoogleAdsConfig
    {
        $leadId = \config('google-ads.lead_conversion_action_id');
        $quoteId = \config('google-ads.quote_conversion_action_id');
        if (!\is_string($leadId)) {
            throw new InvalidConfigurationException('GOOGLE_ADS_LEAD_CONVERSION_ID');
        }
        if (!\is_string($quoteId)) {
            throw new InvalidConfigurationException('GOOGLE_ADS_QUOTE_CONVERSION_ID');
        }

        return self::createConfig()->withConversionActionIds($leadId, $quoteId);
    }

    private static function buildTransport(GoogleAdsConfig $config, TransientLogThrottle $logThrottle): GoogleAdsTransport
    {
        return new GoogleAdsTransport(self::buildSdkClient($config), $config, $logThrottle);
    }

    private static function buildSdkClient(GoogleAdsConfig $config): SdkGoogleAdsClient
    {
        $oauth = new OAuth2TokenBuilder()
            ->withClientId($config->clientId)
            ->withClientSecret($config->clientSecret)
            ->withRefreshToken($config->refreshToken)
            ->build();

        $builder = new GoogleAdsClientBuilder()
            ->withOAuth2Credential($oauth)
            ->withDeveloperToken($config->developerToken);

        if ($config->loginCustomerId !== null) {
            $builder = $builder->withLoginCustomerId((int) $config->loginCustomerId);
        }

        return $builder->build();
    }
}
