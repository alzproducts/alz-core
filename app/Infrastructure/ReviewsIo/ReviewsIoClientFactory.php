<?php

declare(strict_types=1);

namespace App\Infrastructure\ReviewsIo;

use App\Application\Contracts\ReviewsIoClientInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Support\Facades\Config;

final class ReviewsIoClientFactory
{
    public static function create(TransientLogThrottle $logThrottle): ReviewsIoClientInterface
    {
        $config = new ReviewsIoConfig(
            apiKey: self::requiredConfigString('reviewsio.api_key', 'REVIEWSIO_API_KEY'),
            storeId: self::requiredConfigString('reviewsio.store_id', 'REVIEWSIO_STORE'),
            timeout: Config::integer('reviewsio.timeout', 30),
            retryTimes: Config::integer('reviewsio.retry_times', 3),
            retryDelay: Config::integer('reviewsio.retry_delay', 100),
        );

        return new ReviewsIoClient(new ReviewsIoHttpTransport($config, $logThrottle));
    }

    /**
     * @throws InvalidConfigurationException When the value is missing or empty
     */
    private static function requiredConfigString(string $configKey, string $envName): string
    {
        $value = \config($configKey);

        if (!\is_string($value) || ($value === '')) {
            throw new InvalidConfigurationException($envName);
        }

        return $value;
    }
}
