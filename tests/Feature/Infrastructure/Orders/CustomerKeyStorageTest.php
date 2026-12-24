<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Orders;

use App\Infrastructure\Linnworks\Repositories\EloquentLinnworksOrderRepository;
use App\Infrastructure\Shopwired\Repositories\EloquentOrderRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Infrastructure\Orders\Support\SavesOrders;
use Tests\TestCase;

#[CoversClass(EloquentOrderRepository::class)]
#[CoversClass(EloquentLinnworksOrderRepository::class)]
final class CustomerKeyStorageTest extends TestCase
{
    use DatabaseTransactions;
    use SavesOrders;

    private const array NO_IDENTITY = ['name' => '', 'email_address' => '', 'postcode' => ''];

    #[Test]
    public function matches_a_customer_across_shopwired_and_linnworks(): void
    {
        $this->saveShopwiredOrder(['email_address' => 'buyer@example.test']);
        $this->saveLinnworksOrder(' Buyer@Example.TEST ');

        self::assertSame(
            \hash_hmac('sha256', 'email:buyer@example.test', (string) \config('app.customer_key_secret')),
            $this->shopwiredKey(),
        );
        self::assertSame($this->shopwiredKey(), $this->linnworksKey());
    }

    #[Test]
    public function stores_null_without_any_identity(): void
    {
        $this->saveShopwiredOrder(self::NO_IDENTITY);
        $this->saveLinnworksOrder('');

        self::assertNull($this->shopwiredKey());
        self::assertNull($this->linnworksKey());
    }

    #[Test]
    public function clears_the_key_when_an_order_is_anonymised(): void
    {
        $this->saveShopwiredOrder();
        self::assertNotNull($this->shopwiredKey());

        $this->saveShopwiredOrder(anonymized: true);

        self::assertNull($this->shopwiredKey());
    }

    #[Test]
    public function saves_the_order_when_the_secret_is_missing(): void
    {
        \config(['app.customer_key_secret' => '']);
        $log = Log::spy();

        $this->saveShopwiredOrder();

        self::assertNull($this->shopwiredKey());
        $log->shouldHaveReceived('error')->withArgs(static fn(string $message): bool => \str_contains($message, 'CUSTOMER_KEY_SECRET'))->once();
    }
}
