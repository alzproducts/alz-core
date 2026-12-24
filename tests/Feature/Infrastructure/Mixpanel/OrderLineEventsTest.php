<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Mixpanel;

use App\Application\Contracts\ErrorReporterInterface;
use App\Application\Contracts\Shopwired\CustomerRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Mixpanel\UseCases\SyncOrdersToMixpanelUseCase;
use App\Domain\Catalog\Order\ValueObjects\Order;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

#[CoversClass(MixpanelProductPurchasedDTO::class)]
#[CoversClass(MixpanelClient::class)]
final class OrderLineEventsTest extends TestCase
{
    private const int ORDER_ID = 10001;

    private const int OTHER_ORDER_ID = 10002;

    private const int CUSTOMER_ID = 501;

    private const string SALT = 'test-salt';

    /** Mixpanel already holds events under this ID: a changed format would send them twice. */
    private const string PRODUCT_INSERT_ID = 'PP-89ae2e37b5143403-16dc368a';

    /**
     * @param array<string, mixed> $line
     */
    #[Test]
    #[DataProvider('linesWithoutProductId')]
    public function skips_an_order_line_with_no_product_id(array $line): void
    {
        $events = $this->syncedProductEvents([
            self::ORDER_ID => [ShopwiredOrderPayload::product(101), $line],
            self::OTHER_ORDER_ID => [ShopwiredOrderPayload::product(102)],
        ]);

        self::assertSame(['SKU-102'], \array_column($events, 'sku'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function linesWithoutProductId(): iterable
    {
        yield 'no SKU' => [ShopwiredOrderPayload::product(0, ['sku' => ''])];
        yield 'with a SKU' => [ShopwiredOrderPayload::product(0, ['sku' => 'VOUCHER'])];
    }

    #[Test]
    public function keeps_the_insert_id_of_a_product_line(): void
    {
        $events = $this->syncedProductEvents([self::ORDER_ID => [ShopwiredOrderPayload::product(101)]]);

        self::assertSame([self::PRODUCT_INSERT_ID], \array_column($events, '$insert_id'));
    }

    /**
     * @param array<int, list<array<string, mixed>>> $linesByOrder
     *
     * @return list<array<string, mixed>> the properties of each product event sent
     */
    private function syncedProductEvents(array $linesByOrder): array
    {
        $parsed = \array_map(
            static fn(int $id, array $lines): ?Order => new ShopwiredOrderWebhookParser()->parseOrder([
                'object' => ShopwiredOrderPayload::order($id, 'PayPal', products: $lines),
            ]),
            \array_keys($linesByOrder),
            $linesByOrder,
        );
        $orders = Mockery::mock(OrderRepositoryInterface::class);
        $orders->allows('getOrdersInDateRange')->andReturn($parsed);
        $customers = Mockery::mock(CustomerRepositoryInterface::class);
        $customers->allows('getTradeStatusByIds')->andReturn([self::CUSTOMER_ID => false]);
        Http::fake([
            '*/export*' => Http::response('{"event":"Checkout Completed","properties":{"order_id_hashed":"another-order"}}'),
            '*/import*' => Http::response([]),
        ]);

        new SyncOrdersToMixpanelUseCase($orders, $customers, $this->client(), Mockery::mock(ErrorReporterInterface::class), self::SALT, new NullLogger())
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
