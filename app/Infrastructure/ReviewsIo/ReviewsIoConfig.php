<?php

declare(strict_types=1);

namespace App\Infrastructure\ReviewsIo;

use App\Domain\Exceptions\InvalidConfigurationException;
use InvalidArgumentException;

final readonly class ReviewsIoConfig
{
    public const int MAX_BATCH_SIZE = 100;

    public const int MAX_SKU_LENGTH = 100;

    public const string SKU_DELIMITER = ';';

    private const string DEFAULT_BASE_URL = 'https://api.reviews.co.uk/';

    private const int MAX_TIMEOUT_SECONDS = 300;

    private const int MAX_RETRY_ATTEMPTS = 10;

    private const int MAX_RETRY_DELAY_MS = 5000;

    /**
     * @throws InvalidConfigurationException When required credentials are empty
     * @throws InvalidArgumentException When numeric parameters are out of bounds
     */
    public function __construct(
        public string $apiKey,
        public string $storeId,
        public string $baseUrl = self::DEFAULT_BASE_URL,
        public int $timeout = 30,
        public int $retryTimes = 3,
        public int $retryDelay = 100,
    ) {
        self::validateCredentials($apiKey, $storeId);
        self::validateTimeout($timeout);
        self::validateRetryTimes($retryTimes);
        self::validateRetryDelay($retryDelay);
    }

    /**
     * @throws InvalidConfigurationException When credentials are empty
     */
    private static function validateCredentials(string $apiKey, string $storeId): void
    {
        if ($apiKey === '') {
            throw new InvalidConfigurationException('reviews_io.api_key', 'Reviews.io API key cannot be empty');
        }

        if ($storeId === '') {
            throw new InvalidConfigurationException('reviews_io.store_id', 'Reviews.io store ID cannot be empty');
        }
    }

    private static function validateTimeout(int $timeout): void
    {
        if (($timeout < 1) || ($timeout > self::MAX_TIMEOUT_SECONDS)) {
            throw new InvalidArgumentException(
                \sprintf('Timeout must be between 1-%d seconds, got %d', self::MAX_TIMEOUT_SECONDS, $timeout),
            );
        }
    }

    private static function validateRetryTimes(int $retryTimes): void
    {
        if (($retryTimes < 0) || ($retryTimes > self::MAX_RETRY_ATTEMPTS)) {
            throw new InvalidArgumentException(
                \sprintf('Retry times must be between 0-%d, got %d', self::MAX_RETRY_ATTEMPTS, $retryTimes),
            );
        }
    }

    private static function validateRetryDelay(int $retryDelay): void
    {
        if (($retryDelay < 0) || ($retryDelay > self::MAX_RETRY_DELAY_MS)) {
            throw new InvalidArgumentException(
                \sprintf('Retry delay must be between 0-%dms, got %d', self::MAX_RETRY_DELAY_MS, $retryDelay),
            );
        }
    }
}
