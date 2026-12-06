<?php

declare(strict_types=1);

namespace App\Infrastructure\GoogleAds;

use App\Domain\Exceptions\InvalidConfigurationException;

final readonly class GoogleAdsConfig
{
    public function __construct(
        public string $clientId,
        public string $clientSecret,
        public string $refreshToken,
        public string $developerToken,
        public string $customerId,
        public ?string $loginCustomerId = null,
        public ?string $leadConversionActionId = null,
        public ?string $quoteConversionActionId = null,
    ) {
        self::rejectEmpty($clientId, 'google-ads.client_id', 'Google Ads client ID cannot be empty');
        self::rejectEmpty($clientSecret, 'google-ads.client_secret', 'Google Ads client secret cannot be empty');
        self::rejectEmpty($refreshToken, 'google-ads.refresh_token', 'Google Ads refresh token cannot be empty');
        self::rejectEmpty($developerToken, 'google-ads.developer_token', 'Google Ads developer token cannot be empty');
        self::rejectEmpty($customerId, 'google-ads.customer_id', 'Google Ads customer ID cannot be empty');
        self::rejectEmpty($loginCustomerId, 'google-ads.login_customer_id', 'Google Ads login customer ID cannot be empty when provided');
        self::rejectEmpty($leadConversionActionId, 'google-ads.lead_conversion_action_id', 'Google Ads lead conversion action ID cannot be empty when provided');
        self::rejectEmpty($quoteConversionActionId, 'google-ads.quote_conversion_action_id', 'Google Ads quote conversion action ID cannot be empty when provided');
        self::requireDigitsOnly($customerId, 'google-ads.customer_id');
        self::requireDigitsOnly($loginCustomerId, 'google-ads.login_customer_id');
    }

    public function withConversionActionIds(string $leadActionId, string $quoteActionId): self
    {
        return new self(
            clientId: $this->clientId,
            clientSecret: $this->clientSecret,
            refreshToken: $this->refreshToken,
            developerToken: $this->developerToken,
            customerId: $this->customerId,
            loginCustomerId: $this->loginCustomerId,
            leadConversionActionId: $leadActionId,
            quoteConversionActionId: $quoteActionId,
        );
    }

    private static function rejectEmpty(?string $value, string $configKey, string $message): void
    {
        if ($value === '') {
            throw new InvalidConfigurationException($configKey, $message);
        }
    }

    private static function requireDigitsOnly(?string $customerId, string $configKey): void
    {
        if ($customerId !== null && \preg_match('/^\d+$/', $customerId) !== 1) {
            throw new InvalidConfigurationException($configKey, 'Google Ads customer IDs must be digits only, without hyphens');
        }
    }
}
