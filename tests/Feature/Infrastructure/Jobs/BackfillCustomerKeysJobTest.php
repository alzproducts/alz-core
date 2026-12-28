<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Jobs;

use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Customer\Repositories\EloquentCustomerKeyBackfillRepository;
use App\Infrastructure\Jobs\Customer\BackfillCustomerKeysJob;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Infrastructure\Orders\Support\SavesOrders;
use Tests\TestCase;

#[CoversClass(BackfillCustomerKeysJob::class)]
#[CoversClass(EloquentCustomerKeyBackfillRepository::class)]
final class BackfillCustomerKeysJobTest extends TestCase
{
    use DatabaseTransactions;
    use SavesOrders;

    private const string LAST_SYNCED_AT = '2026-03-01 09:00:00+00';

    #[Test]
    public function fills_missing_keys(): void
    {
        $this->saveShopwiredOrder();
        $this->saveLinnworksOrder('buyer@example.test');
        $keyOnSave = $this->shopwiredKey();
        $this->forgetKeys();

        BackfillCustomerKeysJob::dispatchSync();

        self::assertNotNull($keyOnSave);
        self::assertSame($keyOnSave, $this->shopwiredKey());
        self::assertSame($keyOnSave, $this->linnworksKey());
        self::assertTrue(DB::table('shopwired.orders')
            ->where('external_id', self::SHOPWIRED_ORDER_ID)
            ->where('updated_at', self::LAST_SYNCED_AT)
            ->exists());
    }

    #[Test]
    public function leaves_anonymised_orders_without_a_key(): void
    {
        $this->saveShopwiredOrder(anonymized: true);

        BackfillCustomerKeysJob::dispatchSync();

        self::assertNull($this->shopwiredKey());
    }

    #[Test]
    public function fails_when_the_secret_is_missing(): void
    {
        \config(['app.customer_key_secret' => '']);

        $this->expectException(InvalidConfigurationException::class);

        BackfillCustomerKeysJob::dispatchSync();
    }

    private function forgetKeys(): void
    {
        $forgotten = ['customer_key' => null, 'updated_at' => self::LAST_SYNCED_AT];
        DB::table('shopwired.orders')->where('external_id', self::SHOPWIRED_ORDER_ID)->update($forgotten);
        DB::table('linnworks.orders')->where('linnworks_order_id', self::LINNWORKS_ORDER_ID)->update($forgotten);
    }
}
