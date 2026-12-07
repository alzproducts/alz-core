<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\OrderClientInterface;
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
final class PreorderCommentSyncTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function a_range_sync_stores_an_order_whose_line_has_an_unreadable_preorder_date(): void
    {
        $order = ShopwiredOrderPayload::order(2_147_297_001, 'PayPal', products: [
            ShopwiredOrderPayload::product(2_147_297_002, ['comments' => 'preorder: soon']),
        ]);
        $transport = Mockery::mock(ShopwiredTransportInterface::class);
        $transport->allows('get')->andReturn(new Response(new PsrResponse(200, [], \json_encode([$order], JSON_THROW_ON_ERROR))));
        $this->app->instance(OrderClientInterface::class, new OrderClient($transport));

        SyncShopwiredOrdersRangeJob::dispatch(
            new DateTimeImmutable('2026-03-15T00:00:00+00:00'),
            new DateTimeImmutable('2026-03-15T23:59:59+00:00'),
        )->onConnection('sync');

        self::assertTrue(DB::table('shopwired.orders')->where('external_id', 2_147_297_001)->exists());
        $line = DB::table('shopwired.order_products')->where('order_external_id', 2_147_297_001)->sole();
        self::assertTrue($line->is_preorder);
        self::assertNull($line->preorder_date);
    }
}
