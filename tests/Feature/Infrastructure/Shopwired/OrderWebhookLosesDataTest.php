<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\QuickBooks\OrderSyncSourceQueryRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\QuickBooks\OrderSync\DTOs\CatchUpCandidateWindowDTO;
use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Catalog\Order\ValueObjects\OrderStatusType;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Shopwired\Parsers\ShopwiredOrderWebhookParser;
use App\Infrastructure\Shopwired\Repositories\EloquentOrderRepository;
use App\Infrastructure\Shopwired\Responses\OrderResponse;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

#[CoversClass(EloquentOrderRepository::class)]
#[CoversClass(OrderResponse::class)]
final class OrderWebhookLosesDataTest extends TestCase
{
    use DatabaseTransactions;

    private const int ORDER_ID = 2_147_296_001;

    #[Test]
    public function a_cancelled_status_webhook_takes_the_order_out_of_the_sales_figures_and_quickbooks(): void
    {
        $this->storeFullOrder();

        $this->repository()->updateStatus(
            IntId::from(self::ORDER_ID),
            new OrderStatus(id: 9, name: OrderStatusType::Cancelled, type: 'cancelled', sortOrder: 9),
        );

        $order = DB::table('shopwired.orders')->where('external_id', self::ORDER_ID)->sole();
        self::assertSame(OrderStatusType::Cancelled->value, $order->status_name);
        self::assertSame('cancelled', $order->lifecycle_status);
    }

    #[Test]
    public function quickbooks_catch_up_leaves_out_an_order_a_status_webhook_cancelled(): void
    {
        $this->storeFullOrder();
        $window = new CatchUpCandidateWindowDTO('realm', new DateTimeImmutable('2026-03-15T00:00:00+00:00'), new DateTimeImmutable('2026-03-16T00:00:00+00:00'));
        $catchUp = $this->app->make(OrderSyncSourceQueryRepositoryInterface::class);
        self::assertContains(self::ORDER_ID, $catchUp->catchUpCandidates($window));

        $this->repository()->updateStatus(
            IntId::from(self::ORDER_ID),
            new OrderStatus(id: 9, name: OrderStatusType::Cancelled, type: 'cancelled', sortOrder: 9),
        );

        self::assertNotContains(self::ORDER_ID, $catchUp->catchUpCandidates($window));
    }

    #[Test]
    public function a_webhook_body_without_products_keeps_the_stored_order_lines(): void
    {
        $this->storeFullOrder();

        $this->saveWebhookWithout('products');

        self::assertSame(1, DB::table('shopwired.order_products')->where('order_external_id', self::ORDER_ID)->count());
    }

    #[Test]
    public function a_webhook_body_without_refunds_keeps_the_stored_refunds(): void
    {
        $this->storeFullOrder();

        $this->saveWebhookWithout('refunds');

        self::assertSame(1, DB::table('shopwired.order_refunds')->where('order_external_id', self::ORDER_ID)->count());
    }

    #[Test]
    public function a_webhook_body_without_discounts_or_admin_comments_keeps_the_stored_rows(): void
    {
        $this->repository()->save(OrderResponse::from([
            ...$this->fullOrder(),
            'discounts' => [['name' => 'SAVE5', 'value' => 5.0]],
            'admin_comments' => [['id' => 88, 'created' => '2026-03-15T10:05:00+00:00', 'content' => 'Call first']],
        ])->toDomain());

        $this->saveWebhook($this->fullOrder());

        self::assertSame(1, DB::table('shopwired.order_discounts')->where('order_external_id', self::ORDER_ID)->count());
        self::assertSame(1, DB::table('shopwired.order_admin_comments')->where('order_external_id', self::ORDER_ID)->count());
    }

    #[Test]
    public function a_webhook_body_with_an_empty_refunds_list_clears_the_stored_refunds(): void
    {
        $this->storeFullOrder();

        $this->saveWebhook([...$this->fullOrder(), 'refunds' => []]);

        self::assertSame(0, DB::table('shopwired.order_refunds')->where('order_external_id', self::ORDER_ID)->count());
    }

    #[Test]
    public function a_full_sync_without_refunds_clears_the_stored_refunds(): void
    {
        $this->storeFullOrder();
        $body = $this->fullOrder();
        unset($body['refunds']);

        $this->repository()->save(OrderResponse::from($body)->toDomain());

        self::assertSame(0, DB::table('shopwired.order_refunds')->where('order_external_id', self::ORDER_ID)->count());
    }

    private function saveWebhookWithout(string $embed): void
    {
        $body = $this->fullOrder();
        unset($body[$embed]);

        $this->saveWebhook($body);
    }

    /** @param array<string, mixed> $body */
    private function saveWebhook(array $body): void
    {
        $order = new ShopwiredOrderWebhookParser()->parseOrder(['object' => $body]);
        self::assertNotNull($order);

        $this->repository()->saveFromWebhook($order);
    }

    private function storeFullOrder(): void
    {
        $this->repository()->save(OrderResponse::from($this->fullOrder())->toDomain());

        self::assertSame(1, DB::table('shopwired.order_products')->where('order_external_id', self::ORDER_ID)->count());
        self::assertSame(1, DB::table('shopwired.order_refunds')->where('order_external_id', self::ORDER_ID)->count());
        self::assertSame('processing', DB::table('shopwired.orders')->where('external_id', self::ORDER_ID)->value('lifecycle_status'));
    }

    /** @return array<string, mixed> */
    private function fullOrder(): array
    {
        return [
            ...ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal', products: [ShopwiredOrderPayload::product(501)]),
            'refunds' => [['id' => 77, 'name' => 'Damaged', 'value' => 5.0]],
        ];
    }

    private function repository(): OrderRepositoryInterface
    {
        return $this->app->make(OrderRepositoryInterface::class);
    }
}
