<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\GoogleAds;

use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\GoogleAds\GoogleAdsConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(GoogleAdsConfig::class)]
final class GoogleAdsConfigTest extends TestCase
{
    #[Test]
    public function it_accepts_digit_only_customer_ids(): void
    {
        $config = self::config(customerId: '1234567890', loginCustomerId: '9876543210');

        self::assertSame('1234567890', $config->customerId);
        self::assertSame('9876543210', $config->loginCustomerId);
    }

    #[Test]
    public function it_rejects_a_hyphenated_customer_id(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::config(customerId: '123-456-7890');
    }

    #[Test]
    public function it_rejects_a_hyphenated_login_customer_id(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        self::config(customerId: '1234567890', loginCustomerId: '987-654-3210');
    }

    private static function config(string $customerId, ?string $loginCustomerId = null): GoogleAdsConfig
    {
        return new GoogleAdsConfig(
            clientId: 'oauth-client-id',
            clientSecret: 'oauth-client-secret',
            refreshToken: 'oauth-refresh-token',
            developerToken: 'developer-token',
            customerId: $customerId,
            loginCustomerId: $loginCustomerId,
        );
    }
}
