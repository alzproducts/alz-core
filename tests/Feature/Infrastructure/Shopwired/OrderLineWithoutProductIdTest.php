<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredOrdersRangeJob;
use App\Infrastructure\Shopwired\Clients\OrderClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

#[CoversNothing]
final class OrderLineWithoutProductIdTest extends TestCase
{
    use DatabaseTransactions;

    private const int ORDER_ID = 2_147_296_001;

    private const int PRODUCT_ID = 2_147_296_002;

    #[Test]
    public function imports_an_order_line_with_no_product_id(): void
    {
        $this->app->instance(OrderClientInterface::class, $this->client([$this->orderPayload()]));

        SyncShopwiredOrdersRangeJob::dispatch(
            new DateTimeImmutable('2026-03-15T00:00:00+00:00'),
            new DateTimeImmutable('2026-03-15T23:59:59+00:00'),
        )->onConnection('sync');

        $lines = DB::table('shopwired.order_products')
            ->where('order_external_id', self::ORDER_ID)
            ->pluck('external_id', 'title')
            ->all();
        \ksort($lines);

        self::assertSame(['Gift voucher' => null, 'Line item' => self::PRODUCT_ID], $lines);
    }

    #[Test]
    public function reads_a_single_order_whose_line_has_no_product_id(): void
    {
        $payload = ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal', products: [$this->voucherPayload()]);

        $order = $this->client($payload)->getOrderById(self::ORDER_ID);

        self::assertNotNull($order->products);
        self::assertSame([null], \array_map(static fn(OrderProduct $line): ?int => $line->productId, $order->products));
        self::assertSame('Gift voucher', $order->products[0]->title);
    }

    #[Test]
    public function round_trips_an_order_line_with_no_product_id(): void
    {
        $order = $this->client($this->orderPayload())->getOrderById(self::ORDER_ID);
        $repository = $this->app->make(OrderRepositoryInterface::class);

        $repository->save($order);

        self::assertNotNull($order->products);
        self::assertSame(
            self::linesByTitle($order->products),
            self::linesByTitle($repository->getByReference(self::ORDER_ID)->products ?? []),
        );
    }

    /**
     * @param array<int, OrderProduct> $products
     *
     * @return array<string, array<string, mixed>>
     */
    private static function linesByTitle(array $products): array
    {
        $lines = [];

        foreach ($products as $product) {
            $lines[$product->title] = \get_object_vars($product);
        }

        \ksort($lines);

        return $lines;
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(): array
    {
        return ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal', products: [
            $this->voucherPayload(),
            ShopwiredOrderPayload::product(self::PRODUCT_ID),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function voucherPayload(): array
    {
        return ShopwiredOrderPayload::product(0, ['title' => 'Gift voucher', 'sku' => '']);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function client(array $body): OrderClient
    {
        $response = new Response(new PsrResponse(200, [], \json_encode($body, JSON_THROW_ON_ERROR)));
        $transport = Mockery::mock(ShopwiredTransportInterface::class);
        $transport->allows('get')->andReturn($response);
        $transport->allows('getResource')->andReturn($response);

        return new OrderClient($transport);
    }
}
