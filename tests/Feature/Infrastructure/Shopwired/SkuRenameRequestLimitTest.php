<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\Product\Commands\UpdateBasicProductCommand;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Infrastructure\Shopwired\Clients\BasicProductUpdateClient;
use App\Infrastructure\Shopwired\Clients\ProductClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Enums\ShopwiredTraffic;
use App\Infrastructure\Shopwired\Factories\ProductDomainFactory;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Shopwired\ShopwiredErrorHandler;
use App\Infrastructure\Shopwired\ShopwiredHttpTransport;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Support\Facades\Http;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Shopwired\ScriptedLimiterRedis;
use Tests\TestCase;

#[CoversClass(BasicProductUpdateClient::class)]
#[CoversClass(ProductClient::class)]
final class SkuRenameRequestLimitTest extends TestCase
{
    private ShopwiredTransportInterface $transport;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response([], 503)]);
        $this->transport = new ShopwiredHttpTransport(
            new ShopwiredConfig(apiKey: 'key', apiSecret: 'secret'),
            new ShopwiredErrorHandler($this->app->make(TransientLogThrottle::class)),
            ScriptedLimiterRedis::limiter(),
            ShopwiredTraffic::Background,
        );
    }

    #[Test]
    public function a_failing_urgent_rename_is_tried_twice(): void
    {
        $repository = Mockery::mock(ProductRepositoryInterface::class);
        $repository->allows('getBasicProduct')->andReturn(new ProductVariation(
            id: 501,
            productExternalId: 500,
            sku: 'OLD',
            priceOverride: null,
            costPrice: null,
            salePrice: null,
            stock: 0,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        ));

        try {
            new BasicProductUpdateClient($this->transport, $repository)
                ->update(new UpdateBasicProductCommand(Sku::fromTrusted('OLD'), newSku: Sku::fromTrusted('NEW')), urgent: true);
            self::fail('The rename did not fail');
        } catch (ExternalServiceUnavailableException) {
            Http::assertSentCount(2);
        }
    }

    #[Test]
    public function a_failing_read_without_retry_is_tried_once(): void
    {
        try {
            new ProductClient($this->transport, $this->app->make(ProductDomainFactory::class))->getProductById(500, retry: false);
            self::fail('The read did not fail');
        } catch (ExternalServiceUnavailableException) {
            Http::assertSentCount(1);
        }
    }
}
