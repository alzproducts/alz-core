<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\ReviewsIo;

use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\ReviewsIo\ReviewsIoClient;
use App\Infrastructure\ReviewsIo\ReviewsIoClientFactory;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Support\Facades\Config;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
#[Group('bypass-finals')]
final class ReviewsIoClientFactoryTest extends TestCase
{
    #[Test]
    public function it_builds_a_client_when_both_credentials_are_set(): void
    {
        Config::set('reviewsio.api_key', 'key');
        Config::set('reviewsio.store_id', 'store');

        self::assertInstanceOf(ReviewsIoClient::class, ReviewsIoClientFactory::create(Mockery::mock(TransientLogThrottle::class)));
    }

    /**
     * @return array<string, array{mixed, mixed, string}>
     */
    public static function missingCredentialProvider(): array
    {
        return [
            'api key missing' => [null, 'store', 'REVIEWSIO_API_KEY'],
            'api key empty' => ['', 'store', 'REVIEWSIO_API_KEY'],
            'store missing' => ['key', null, 'REVIEWSIO_STORE'],
            'store empty' => ['key', '', 'REVIEWSIO_STORE'],
            'both missing reports the api key first' => [null, null, 'REVIEWSIO_API_KEY'],
        ];
    }

    #[Test]
    #[DataProvider('missingCredentialProvider')]
    public function it_names_the_missing_credential(mixed $apiKey, mixed $storeId, string $expectedConfigKey): void
    {
        Config::set('reviewsio.api_key', $apiKey);
        Config::set('reviewsio.store_id', $storeId);

        try {
            ReviewsIoClientFactory::create(Mockery::mock(TransientLogThrottle::class));
            self::fail('Expected InvalidConfigurationException');
        } catch (InvalidConfigurationException $e) {
            self::assertSame($expectedConfigKey, $e->configKey);
        }
    }
}
