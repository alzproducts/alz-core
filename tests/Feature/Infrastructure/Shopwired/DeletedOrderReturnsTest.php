<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\QuickBooks\OrderSyncSourceQueryRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\QuickBooks\OrderSync\DTOs\CatchUpCandidateWindowDTO;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Jobs\Shopwired\SyncShopwiredOrderJob;
use App\Infrastructure\Shopwired\Responses\OrderResponse;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

final class DeletedOrderReturnsTest extends TestCase
{
    use DatabaseTransactions;

    private const int ORDER_ID = 2_147_296_901;

    #[Test]
    public function an_order_deleted_between_fetch_and_save_stays_deleted(): void
    {
        $repo = $this->app->make(OrderRepositoryInterface::class);
        $order = OrderResponse::from(ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal', products: [ShopwiredOrderPayload::product(501)]))->toDomain();
        $repo->save($order);

        $client = $this->createStub(OrderClientInterface::class);
        $client->method('getOrderById')->willReturnCallback(static function () use ($repo, $order): Order {
            $repo->deleteByExternalId(IntId::from(self::ORDER_ID)); // the order.deleted webhook lands while the reply is in hand

            return $order;
        });
        $this->app->instance(OrderClientInterface::class, $client);
        $this->app->call([new SyncShopwiredOrderJob(IntId::from(self::ORDER_ID)), 'handle']);

        $window = new CatchUpCandidateWindowDTO('realm', new DateTimeImmutable('2026-03-15T00:00:00+00:00'), new DateTimeImmutable('2026-03-16T00:00:00+00:00'));
        $inQuickBooks = \in_array(self::ORDER_ID, $this->app->make(OrderSyncSourceQueryRepositoryInterface::class)->catchUpCandidates($window), true);
        self::assertSame([0, false], [DB::table('shopwired.orders')->where('external_id', self::ORDER_ID)->count(), $inQuickBooks], '[rows, picked for QuickBooks]');
    }

    #[Test]
    public function an_order_deleted_before_its_first_save_is_not_saved_by_a_sync_or_a_webhook(): void
    {
        $repo = $this->app->make(OrderRepositoryInterface::class);
        $order = OrderResponse::from(ShopwiredOrderPayload::order(self::ORDER_ID, 'PayPal'))->toDomain();

        try {
            $repo->deleteByExternalId(IntId::from(self::ORDER_ID));
            self::fail('The order was never saved, so there is none to delete');
        } catch (RecordNotFoundException) {
        }
        $repo->saveMany([$order]);
        $repo->saveFromWebhook($order);

        self::assertSame(0, DB::table('shopwired.orders')->where('external_id', self::ORDER_ID)->count());
    }
}
