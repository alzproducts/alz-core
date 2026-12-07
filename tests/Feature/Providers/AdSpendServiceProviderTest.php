<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Application\AdSpend\Services\ProductSpendClientResolverService;
use App\Application\Conversion\Enums\AdPlatform;
use App\Infrastructure\BingAds\BingAdsProductSpendClient;
use App\Providers\AdSpendServiceProvider;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** @see AdSpendServiceProvider */
#[CoversNothing]
final class AdSpendServiceProviderTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config()->set([
            'google-ads.developer_token' => null,
            'bing-ads.client_id' => 'client-id',
            'bing-ads.client_secret' => 'client-secret',
            'bing-ads.refresh_token' => 'refresh-token',
            'bing-ads.developer_token' => 'developer-token',
            'bing-ads.account_id' => '123',
            'bing-ads.customer_id' => '456',
        ]);
    }

    #[Test]
    public function bing_credentials_register_the_bing_product_spend_client(): void
    {
        $clients = $this->app->make(ProductSpendClientResolverService::class);

        $this->assertSame([AdPlatform::Bing], $clients->platforms());
        $this->assertInstanceOf(BingAdsProductSpendClient::class, $clients->clientFor(AdPlatform::Bing));
    }

    #[Test]
    public function without_bing_credentials_no_bing_client_is_registered(): void
    {
        \config()->set('bing-ads.client_secret', null);

        $this->assertSame([], $this->app->make(ProductSpendClientResolverService::class)->platforms());
    }
}
