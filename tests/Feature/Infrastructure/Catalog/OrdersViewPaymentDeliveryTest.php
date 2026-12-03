<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Domain\Catalog\Order\ValueObjects\RawPaymentMethod;
use App\Domain\QuickBooks\OrderSync\Enums\DocType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Schema test for migration 2026_12_03_400000: `payment_type` and `absorbed_delivery_estimate` on `catalog.orders_view` (COR-424).
 */
#[CoversNothing]
final class OrdersViewPaymentDeliveryTest extends TestCase
{
    use DatabaseTransactions;

    private int $nextId = 2147470000;

    #[Test]
    public function payment_type_is_credit_exactly_when_doc_type_is_invoice_for_every_raw_method(): void
    {
        foreach (RawPaymentMethod::cases() as $case) {
            $id = $this->insertOrder(['payment_method_raw' => $case->value]);

            $expected = DocType::forPaymentMethod($case) === DocType::Invoice ? 'ACCOUNT' : 'CHECKOUT';

            self::assertSame($expected, $this->viewValue($id, 'payment_type'), $case->value);
        }
    }

    #[Test]
    public function null_raw_method_with_admin_is_credit(): void
    {
        $id = $this->insertOrder(['payment_method_raw' => null, 'payment_method' => 'admin']);

        self::assertSame('ACCOUNT', $this->viewValue($id, 'payment_type'));
    }

    #[Test]
    public function null_raw_method_with_card_is_paid(): void
    {
        $id = $this->insertOrder(['payment_method_raw' => null, 'payment_method' => 'card']);

        self::assertSame('CHECKOUT', $this->viewValue($id, 'payment_type'));
    }

    #[Test]
    public function free_standard_order_costs_the_standard_rate(): void
    {
        $id = $this->insertOrder(['shipping_total_net' => '0.000000', 'shipping_method' => 'Free Standard (2-3 Working Days)']);

        self::assertSame(3.5, (float) $this->viewValue($id, 'absorbed_delivery_estimate'));
    }

    #[Test]
    public function free_express_order_costs_the_express_rate(): void
    {
        $id = $this->insertOrder(['shipping_total_net' => '0.000000', 'shipping_method' => 'Free Express - Next Working Day']);

        self::assertSame(4.5, (float) $this->viewValue($id, 'absorbed_delivery_estimate'));
    }

    #[Test]
    public function free_order_without_a_shipping_method_costs_the_standard_rate(): void
    {
        $id = $this->insertOrder(['shipping_total_net' => '0.000000', 'shipping_method' => null]);

        self::assertSame(3.5, (float) $this->viewValue($id, 'absorbed_delivery_estimate'));
    }

    #[Test]
    public function an_order_with_paid_shipping_costs_nothing(): void
    {
        $id = $this->insertOrder([
            'shipping_total_net' => '3.950000',
            'sub_total_net' => '60.000000',
            'shipping_method' => 'Express - Next Working Day',
        ]);

        self::assertSame(0.0, (float) $this->viewValue($id, 'absorbed_delivery_estimate'));
    }

    #[Test]
    public function absorbed_delivery_estimate_follows_the_rate_table(): void
    {
        DB::table('catalog.free_delivery_shipping_costs')->where('delivery_type', 'Standard')->update(['cost' => '3.90']);
        $id = $this->insertOrder(['shipping_total_net' => '0.000000', 'shipping_method' => 'Free Standard (2-3 Working Days)']);

        self::assertSame(3.9, (float) $this->viewValue($id, 'absorbed_delivery_estimate'));
    }

    #[Test]
    public function free_order_with_an_adhoc_shipping_line_costs_nothing(): void
    {
        foreach (['100324', '1005688'] as $sku) {
            $id = $this->insertOrder(['shipping_total_net' => '0.000000', 'shipping_method' => 'Free Standard (2-3 Working Days)']);
            $this->insertLine($id, $sku);

            self::assertSame(0.0, (float) $this->viewValue($id, 'absorbed_delivery_estimate'), $sku);
        }
    }

    #[Test]
    public function free_order_with_only_other_lines_costs_the_standard_rate(): void
    {
        $id = $this->insertOrder(['shipping_total_net' => '0.000000', 'shipping_method' => 'Free Standard (2-3 Working Days)']);
        $this->insertLine($id, 'ORDINARY-SKU');

        self::assertSame(3.5, (float) $this->viewValue($id, 'absorbed_delivery_estimate'));
    }

    private function insertLine(int $orderExternalId, string $sku): void
    {
        DB::table('shopwired.order_products')->insert([
            'order_id' => DB::table('shopwired.orders')->where('external_id', $orderExternalId)->value('id'),
            'order_external_id' => $orderExternalId,
            'external_id' => 1,
            'title' => 'Test line',
            'sku' => $sku,
            'price' => '1.000000',
            'price_vat' => '1.200000',
            'total' => '1.000000',
            'total_vat' => '1.200000',
            'original_price' => '1.000000',
            'quantity' => 1,
            'vat_rate' => '20.0',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);
    }

    private function viewValue(int $externalId, string $column): mixed
    {
        $row = DB::selectOne("SELECT {$column} AS value FROM catalog.orders_view WHERE external_id = ?", [$externalId]);

        self::assertNotNull($row, "order {$externalId} missing from the view");

        return $row->value;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function insertOrder(array $overrides): int
    {
        $externalId = $this->nextId++;

        DB::table('shopwired.orders')->insert([
            'external_id' => $externalId,
            'reference' => $externalId,
            'total' => '10.000000',
            'sub_total_net' => '10.000000',
            'shipping_total_net' => '0.000000',
            'status_name' => 'Processing',
            'status_type' => 'processing',
            'lifecycle_status' => 'processing',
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
            'payment_method_raw' => null,
            'order_placed_at' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
            ...$overrides,
        ]);

        return $externalId;
    }
}
