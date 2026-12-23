<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Domain\Exceptions\InvalidConfigurationException;
use InvalidArgumentException;

final readonly class ShopwiredConfig
{
    public const string DEFAULT_BASE_URL = 'https://api.ecommerceapi.uk/v1';

    public const array PERSONAL_FIELDS = ['province', 'vat number', 'date of birth'];

    private const int MAX_TIMEOUT_SECONDS = 300;

    /**
     * @throws InvalidConfigurationException
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $apiKey,
        public string $apiSecret,
        public string $baseUrl = self::DEFAULT_BASE_URL,
        public int $timeout = 30,
    ) {
        if ($apiKey === '') {
            throw new InvalidConfigurationException('shopwired.api_key', 'Shopwired API key cannot be empty');
        }

        if ($apiSecret === '') {
            throw new InvalidConfigurationException('shopwired.api_secret', 'Shopwired API secret cannot be empty');
        }

        if (($timeout < 1) || ($timeout > self::MAX_TIMEOUT_SECONDS)) {
            throw new InvalidArgumentException(
                \sprintf('Timeout must be between 1-%d seconds, got %d', self::MAX_TIMEOUT_SECONDS, $timeout),
            );
        }
    }
}
