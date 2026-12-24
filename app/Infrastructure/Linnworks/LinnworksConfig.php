<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks;

use App\Domain\Exceptions\InvalidConfigurationException;
use InvalidArgumentException;

final readonly class LinnworksConfig
{
    public const string DEFAULT_AUTH_URL = 'https://api.linnworks.net/api/Auth/AuthorizeByApplication';

    public const array PERSONAL_FIELDS = ['region', 'contact name', 'buyer name', 'tel number', 'fax number'];

    private const int MAX_TIMEOUT_SECONDS = 300;

    private const int MAX_CACHE_TTL_BUFFER = 3600;

    public string $authUrl;

    /**
     * @param string $applicationId
     * @param string $applicationSecret
     * @param string $installationToken
     * @param int $timeout
     * @param int $cacheTtlBuffer
     * @param string|null $authUrl
     *
     * @throws InvalidConfigurationException
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $applicationId,
        public string $applicationSecret,
        public string $installationToken,
        public int $timeout = 30,
        public int $cacheTtlBuffer = 300,
        ?string $authUrl = null,
    ) {
        if ($applicationId === '') {
            throw new InvalidConfigurationException('linnworks.application_id', 'Linnworks application ID cannot be empty');
        }

        if ($applicationSecret === '') {
            throw new InvalidConfigurationException('linnworks.application_secret', 'Linnworks application secret cannot be empty');
        }

        if ($installationToken === '') {
            throw new InvalidConfigurationException('linnworks.installation_token', 'Linnworks installation token cannot be empty');
        }

        if ($timeout < 1 || $timeout > self::MAX_TIMEOUT_SECONDS) {
            throw new InvalidArgumentException(
                \sprintf('Timeout must be between 1-%d seconds, got %d', self::MAX_TIMEOUT_SECONDS, $timeout),
            );
        }

        if ($cacheTtlBuffer < 0 || $cacheTtlBuffer > self::MAX_CACHE_TTL_BUFFER) {
            throw new InvalidArgumentException(
                \sprintf('Cache TTL buffer must be between 0-%d seconds, got %d', self::MAX_CACHE_TTL_BUFFER, $cacheTtlBuffer),
            );
        }

        $this->authUrl = ($authUrl === null || $authUrl === '') ? self::DEFAULT_AUTH_URL : $authUrl;
    }
}
