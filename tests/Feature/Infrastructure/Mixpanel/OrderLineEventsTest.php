<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Mixpanel;

use App\Application\Contracts\Shopwired\CustomerRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Mixpanel\UseCases\SyncOrdersToMixpanelUseCase;
use App\Infrastructure\Mixpanel\DTOs\MixpanelProductPurchasedDTO;
use App\Infrastructure\Mixpanel\MixpanelClient;
use App\Infrastructure\Mixpanel\MixpanelConfig;
use App\Infrastructure\Mixpanel\MixpanelHttpTransport;
use App\Infrastructure\Shopwired\Parsers\ShopwiredOrderWebhookParser;
use App\Infrastructure\Support\TransientLogThrottle;
use DateTimeImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

#[CoversClass(MixpanelProductPurchasedDTO::class)]
#[CoversClass(MixpanelClient::class)]
final class OrderLineEventsTest extends TestCase
{
    private const int ORDER_ID = 10001;

    private const int CUSTOMER_ID = 501;

    private const string SALT = 'test-salt';

    /** The insert ID sent for product 101 of order 10001 before line positions were added. */
    private const string FIRST_LINE_INSERT_ID = 'PP-89ae2e37b5143403-16dc368a';

    #[Test]
    public function sends_an_order_line_with_no_sku_or_product_id(): void
    {
        $events = $this->syncedProductEvents([
            ShopwiredOrderPayload::product(0, ['title' => 'Gift voucher', 'sku' => '']),
            ShopwiredOrderPayload::product(101),
        ]);

        self::assertSame(['Gift voucher' => '', 'Line item' => 'SKU-101'], \array_column($events, 'sku', 'name'));
    }

    #[Test]
    public function gives_each_order_line_its_own_insert_id(): void
    {
        $insertIds = \array_column($this->syncedProductEvents([
            ShopwiredOrderPayload::product(101),
            ShopwiredOrderPayload::product(0),
            ShopwiredOrderPayload::product(101),
            ShopwiredOrderPayload::product(0),
            ShopwiredOrderPayload::product(101),
        ]), '$insert_id');

        self::assertCount(5, $insertIds);
        self::assertCount(5, \array_unique($insertIds));
    }

    #[Test]
    public function keeps_the_insert_id_of_a_products_first_line(): void
    {
        $events = $this->syncedProductEvents([
            ShopwiredOrderPayload::product(0),
            ShopwiredOrderPayload::product(101),
            ShopwiredOrderPayload::product(101),
        ]);

        self::assertSame(self::FIRST_LINE_INSERT_ID, $events[1]['$insert_id']);
    }

    #[Test]
    public function a_line_keeps_its_insert_id_when_the_order_lines_come_back_in_another_order(): void
    {
        $lines = [
            ShopwiredOrderPayload::product(101, ['title' => 'Small']),
            ShopwiredOrderPayload::product(0, ['title' => 'Gift voucher', 'sku' => '']),
            ShopwiredOrderPayload::product(101, ['title' => 'Large']),
        ];

        $sent = \array_column($this->syncedProductEvents($lines), '$insert_id', 'name');
        $resent = \array_column($this->syncedProductEvents(\array_reverse($lines)), '$insert_id', 'name');
        \ksort($sent);
        \ksort($resent);

        self::assertSame($sent, $resent);
    }

    /**
     * @param list<array<string, mixed>> $lines
     *
     * @return list<array<string, mixed>> the properties of each product event sent
     */
    private function syncedProductEvents(array $lines): array
    {
        $order = new ShopwiredOrderWebhookParser()->parseOrder([
            'object' => ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal', products: $lines),
        ]);
        self::assertNotNull($order);
        $orders = Mockery::mock(OrderRepositoryInterface::class);
        $orders->allows('getOrdersInDateRange')->andReturn([$order]);
        $customers = Mockery::mock(CustomerRepositoryInterface::class);
        $customers->allows('getTradeStatusByIds')->andReturn([self::CUSTOMER_ID => false]);
        Http::fake([
            '*/export*' => Http::response('{"event":"Checkout Completed","properties":{"order_id_hashed":"another-order"}}'),
            '*/import*' => Http::response([]),
        ]);

        new SyncOrdersToMixpanelUseCase($orders, $customers, $this->client(), self::SALT, new NullLogger())
            ->execute(new DateTimeImmutable('2026-03-15'), new DateTimeImmutable('2026-03-16'));

        $imports = Http::recorded(static fn(Request $request): bool => \str_contains($request->url(), '/import'));
        self::assertNotEmpty($imports);

        return \array_values(\array_column(
            \array_filter($imports->last()[0]->data(), static fn(array $event): bool => $event['event'] === 'Product Purchased'),
            'properties',
        ));
    }

    private function client(): MixpanelClient
    {
        $config = new MixpanelConfig(
            dataApiBaseUrl: 'https://api-eu.mixpanel.com',
            exportApiBaseUrl: 'https://data-eu.mixpanel.com',
            serviceAccountUsername: 'test-username',
            serviceAccountPassword: 'test-password',
            projectId: 'test-project',
            frontendOrderHashSalt: self::SALT,
            lookupTableIds: [],
        );

        return new MixpanelClient(new MixpanelHttpTransport($config, $this->app->make(TransientLogThrottle::class)), $config);
    }
}
