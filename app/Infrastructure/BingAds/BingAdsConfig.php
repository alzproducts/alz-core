<?php

declare(strict_types=1);

namespace App\Infrastructure\BingAds;

use App\Domain\Exceptions\InvalidConfigurationException;
use InvalidArgumentException;

final readonly class BingAdsConfig
{
    public const string AUTHORIZE_URL = 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize';

    public const string TOKEN_URL = 'https://login.microsoftonline.com/common/oauth2/v2.0/token';

    public const string SCOPE = 'https://ads.microsoft.com/msads.manage offline_access';

    private const int MAX_POLL_INTERVAL_SECONDS = 120;

    private const int MAX_POLL_ATTEMPTS = 100;

    /**
     * @throws InvalidConfigurationException
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $clientId,
        public string $clientSecret,
        public string $refreshToken,
        public string $developerToken,
        public string $accountId,
        public string $customerId,
        public string $environment = 'Production',
        public int $reportPollIntervalSeconds = 10,
        public int $reportPollMaxAttempts = 30,
        public ?string $offlineLeadConversionGoalName = null,
    ) {
        self::validateRequiredStrings([
            'bing-ads.client_id' => [$clientId, 'Bing Ads client ID cannot be empty'],
            'bing-ads.client_secret' => [$clientSecret, 'Bing Ads client secret cannot be empty'],
            'bing-ads.refresh_token' => [$refreshToken, 'Bing Ads refresh token cannot be empty'],
            'bing-ads.developer_token' => [$developerToken, 'Bing Ads developer token cannot be empty'],
            'bing-ads.account_id' => [$accountId, 'Bing Ads account ID cannot be empty'],
            'bing-ads.customer_id' => [$customerId, 'Bing Ads customer ID cannot be empty'],
        ]);
        self::validateRanges($environment, $reportPollIntervalSeconds, $reportPollMaxAttempts);

        if ($offlineLeadConversionGoalName !== null) {
            self::validateRequiredStrings([
                'bing-ads.offline_lead_conversion_goal_name' => [$offlineLeadConversionGoalName, 'Bing Ads offline lead conversion goal name cannot be empty when provided'],
            ]);
        }
    }

    public function withOfflineLeadConversionGoalName(string $offlineLeadConversionGoalName): self
    {
        return new self(
            clientId: $this->clientId,
            clientSecret: $this->clientSecret,
            refreshToken: $this->refreshToken,
            developerToken: $this->developerToken,
            accountId: $this->accountId,
            customerId: $this->customerId,
            environment: $this->environment,
            reportPollIntervalSeconds: $this->reportPollIntervalSeconds,
            reportPollMaxAttempts: $this->reportPollMaxAttempts,
            offlineLeadConversionGoalName: $offlineLeadConversionGoalName,
        );
    }

    /**
     * @param array<string, array{string, string}> $fields
     *
     * @throws InvalidConfigurationException
     */
    private static function validateRequiredStrings(array $fields): void
    {
        foreach ($fields as $configKey => [$value, $message]) {
            if ($value === '') {
                throw new InvalidConfigurationException($configKey, $message);
            }
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function validateRanges(string $environment, int $reportPollIntervalSeconds, int $reportPollMaxAttempts): void
    {
        if (! \in_array($environment, ['Production', 'Sandbox'], true)) {
            throw new InvalidArgumentException(
                \sprintf("Bing Ads environment must be 'Production' or 'Sandbox', got '%s'", $environment),
            );
        }

        if (($reportPollIntervalSeconds < 1) || ($reportPollIntervalSeconds > self::MAX_POLL_INTERVAL_SECONDS)) {
            throw new InvalidArgumentException(
                \sprintf('Report poll interval must be between 1-%d seconds, got %d', self::MAX_POLL_INTERVAL_SECONDS, $reportPollIntervalSeconds),
            );
        }

        if (($reportPollMaxAttempts < 1) || ($reportPollMaxAttempts > self::MAX_POLL_ATTEMPTS)) {
            throw new InvalidArgumentException(
                \sprintf('Report poll max attempts must be between 1-%d, got %d', self::MAX_POLL_ATTEMPTS, $reportPollMaxAttempts),
            );
        }
    }
}
