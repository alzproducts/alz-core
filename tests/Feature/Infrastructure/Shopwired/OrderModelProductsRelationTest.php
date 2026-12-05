<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\Models\OrderModel;
use App\Infrastructure\Shopwired\Models\OrderProductModel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(OrderModel::class)]
final class OrderModelProductsRelationTest extends TestCase
{
    use DatabaseTransactions;

    private const int ORDER_EXTERNAL_ID = 2147462001;

    private const int PRODUCT_EXTERNAL_ID = 2147462011;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $orderId = $this->insertOrder();
        $this->insertOrderProduct($orderId);
        DB::table('shopwired.order_product_extra_data')->insert([
            'order_external_id' => self::ORDER_EXTERNAL_ID,
            'external_id' => self::PRODUCT_EXTERNAL_ID,
            'sku_override' => 'OVERRIDDEN-SKU',
        ]);
    }

    #[Test]
    public function eager_loaded_products_read_the_sku_override_from_the_resolved_view(): void
    {
        $order = OrderModel::query()->with('products')->where('external_id', self::ORDER_EXTERNAL_ID)->sole();

        self::assertSame(['OVERRIDDEN-SKU'], $order->products->pluck('sku')->all());
        self::assertSame(OrderProductModel::RESOLVED_VIEW, $order->products->sole()->getTable());
    }

    #[Test]
    public function lazy_loaded_products_read_the_sku_override_from_the_resolved_view(): void
    {
        $order = OrderModel::query()->where('external_id', self::ORDER_EXTERNAL_ID)->sole();

        self::assertSame(['OVERRIDDEN-SKU'], $order->products->pluck('sku')->all());
    }

    private function insertOrder(): string
    {
        $now = CarbonImmutable::now();
        DB::table('shopwired.orders')->insert([
            'external_id' => self::ORDER_EXTERNAL_ID,
            'reference' => self::ORDER_EXTERNAL_ID,
            'total' => '10.000000',
            'sub_total_net' => '10.000000',
            'shipping_total_net' => '0.000000',
            'status_id' => 73876,
            'status_name' => 'Processing',
            'status_type' => 'processing',
            'lifecycle_status' => 'processing',
            'is_archived' => false,
            'customer_id' => 1,
            'customer_type' => 1,
            'billing_name' => 'Test Buyer',
            'billing_email' => 'buyer@example.test',
            'billing_address_line1' => '1 Test Street',
            'billing_city' => 'Testville',
            'billing_postcode' => 'TE1 1ST',
            'billing_country' => 'United Kingdom',
            'delivery_name' => 'Test Buyer',
            'delivery_email' => 'buyer@example.test',
            'delivery_address_line1' => '1 Test Street',
            'delivery_city' => 'Testville',
            'delivery_postcode' => 'TE1 1ST',
            'delivery_country' => 'United Kingdom',
            'shipping_charge_net' => '0.000000',
            'payment_method' => 'card',
            'order_placed_at' => $now->subDay(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var string */
        return DB::table('shopwired.orders')->where('external_id', self::ORDER_EXTERNAL_ID)->value('id');
    }

    private function insertOrderProduct(string $orderId): void
    {
        $now = CarbonImmutable::now();
        DB::table('shopwired.order_products')->insert([
            'order_id' => $orderId,
            'order_external_id' => self::ORDER_EXTERNAL_ID,
            'external_id' => self::PRODUCT_EXTERNAL_ID,
            'title' => 'Line item',
            'sku' => 'ORIGINAL-SKU',
            'price' => 10,
            'price_vat' => 2,
            'total' => 10,
            'total_vat' => 2,
            'original_price' => 10,
            'quantity' => 1,
            'vat_rate' => 20,
            'is_preorder' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
