<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Infrastructure\Shopwired\Parsers\ShopwiredOrderWebhookParser;
use App\Infrastructure\Shopwired\Repositories\EloquentOrderRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Unit\Infrastructure\Shopwired\Fixtures\ShopwiredOrderPayload;

#[CoversClass(EloquentOrderRepository::class)]
final class EloquentOrderRepositoryGetByReferenceTest extends TestCase
{
    use DatabaseTransactions;

    private const int REFERENCE = 2147463000;

    private const int OLDER_ID = 2147463001;

    private const int NEWER_ID = 2147463002;

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function editedOrders(): iterable
    {
        yield 'newest live edit wins' => ['processing', 'processing', self::NEWER_ID];
        yield 'cancelled newer edit loses' => ['processing', 'cancelled', self::OLDER_ID];
        yield 'refunded newer edit loses' => ['processing', 'refunded', self::OLDER_ID];
        yield 'all closed falls back to newest' => ['cancelled', 'refunded', self::NEWER_ID];
    }

    #[Test]
    #[DataProvider('editedOrders')]
    public function it_selects_the_same_row_as_the_deduplicated_view(string $olderLifecycle, string $newerLifecycle, int $expectedId): void
    {
        $this->insertOrder(self::OLDER_ID, $olderLifecycle);
        $this->insertOrder(self::NEWER_ID, $newerLifecycle);

        $order = $this->app->make(OrderRepositoryInterface::class)->getByReference(self::REFERENCE);

        self::assertSame($expectedId, $order->id);
    }

    private function insertOrder(int $externalId, string $lifecycle): void
    {
        $order = new ShopwiredOrderWebhookParser()->parseOrder(['object' => ShopwiredOrderPayload::order($externalId, 'Credit')]);
        self::assertNotNull($order);
        $this->app->make(OrderRepositoryInterface::class)->saveFromWebhook($order);

        DB::table('shopwired.orders')
            ->where('external_id', $externalId)
            ->update(['reference' => self::REFERENCE, 'lifecycle_status' => $lifecycle]);
    }
}
