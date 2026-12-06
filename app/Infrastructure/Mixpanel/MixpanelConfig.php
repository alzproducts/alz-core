<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel;

use App\Domain\Exceptions\InvalidConfigurationException;
use InvalidArgumentException;

final readonly class MixpanelConfig
{
    public const string MAIN_API_URL = 'https://mixpanel.com';

    public const string DEFAULT_DATA_API_URL = 'https://api-eu.mixpanel.com';

    public const int MAX_INSERT_ID_LENGTH = 36;

    private const int MAX_TIMEOUT_SECONDS = 300;

    private const int MAX_RETRY_ATTEMPTS = 10;

    private const int MAX_RETRY_DELAY_MS = 5000;

    /**
     * @param array<string, string> $lookupTableIds
     *
     * @throws InvalidConfigurationException
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $dataApiBaseUrl,
        public string $exportApiBaseUrl,
        public string $serviceAccountUsername,
        public string $serviceAccountPassword,
        public string $projectId,
        public string $frontendOrderHashSalt,
        public array $lookupTableIds,
        public int $timeoutSeconds = 30,
        public int $retryTimes = 3,
        public int $retryDelayMs = 100,
        public bool $allowEmptyExport = false,
    ) {
        self::validateRequiredStrings([
            'mixpanel.base_url' => [$dataApiBaseUrl, 'Mixpanel data API base URL cannot be empty'],
            'mixpanel.export_api_base_url' => [$exportApiBaseUrl, 'Mixpanel export API base URL cannot be empty'],
            'mixpanel.service_account_username' => [$serviceAccountUsername, 'Mixpanel service account username cannot be empty'],
            'mixpanel.service_account_password' => [$serviceAccountPassword, 'Mixpanel service account password cannot be empty'],
            'mixpanel.project_id' => [$projectId, 'Mixpanel project ID cannot be empty'],
            'mixpanel.analytics_salt' => [$frontendOrderHashSalt, 'Analytics salt cannot be empty'],
        ]);
        self::validateRanges($timeoutSeconds, $retryTimes, $retryDelayMs);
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
    private static function validateRanges(int $timeoutSeconds, int $retryTimes, int $retryDelayMs): void
    {
        if (($timeoutSeconds < 1) || ($timeoutSeconds > self::MAX_TIMEOUT_SECONDS)) {
            throw new InvalidArgumentException(
                \sprintf('Timeout must be between 1-%d seconds, got %d', self::MAX_TIMEOUT_SECONDS, $timeoutSeconds),
            );
        }

        if (($retryTimes < 0) || ($retryTimes > self::MAX_RETRY_ATTEMPTS)) {
            throw new InvalidArgumentException(
                \sprintf('Retry times must be between 0-%d, got %d', self::MAX_RETRY_ATTEMPTS, $retryTimes),
            );
        }

        if (($retryDelayMs < 0) || ($retryDelayMs > self::MAX_RETRY_DELAY_MS)) {
            throw new InvalidArgumentException(
                \sprintf('Retry delay must be between 0-%dms, got %d', self::MAX_RETRY_DELAY_MS, $retryDelayMs),
            );
        }
    }
}
