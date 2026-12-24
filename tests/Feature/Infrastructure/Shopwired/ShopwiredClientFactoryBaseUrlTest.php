<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\ShopwiredClientFactory;
use App\Infrastructure\Shopwired\ShopwiredHttpTransport;
use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversNothing]
final class ShopwiredClientFactoryBaseUrlTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config([
            'shopwired.api_key' => 'verify-placeholder',
            'shopwired.api_secret' => 'verify-placeholder',
            'shopwired.log_level' => null,
        ]);
        Http::fake(['*' => Http::response([])]);
        $this->app->instance(ShopwiredRateLimiter::class, ScriptedLimiterRedis::limiter());
    }

    #[Test]
    public function a_set_base_url_sends_requests_to_that_host(): void
    {
        \config(['shopwired.base_url' => 'http://shopwired-fake:8080/v1']);

        $this->sendProductsRequest();

        Http::assertSent(static fn(Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'http://shopwired-fake:8080/v1/products');
    }

    #[Test]
    public function an_unset_base_url_sends_requests_to_the_production_api(): void
    {
        \config(['shopwired.base_url' => null]);

        $this->sendProductsRequest();

        Http::assertSent(static fn(Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.ecommerceapi.uk/v1/products');
    }

    private function sendProductsRequest(): void
    {
        $transport = $this->app->make(ShopwiredClientFactory::class)->getTransport($this->app->make(TransientLogThrottle::class));

        self::assertInstanceOf(ShopwiredHttpTransport::class, $transport);

        $transport->get('products', retry: false);
    }
}
