<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seeds ShopWired orders, their lines and Linnworks supplier costs for the product profit report.
 *
 * The using class sets `$nextShopwiredExternalId` to a range no other test seeds.
 */
trait SeedsProductProfitOrders
{
    protected const string FREE_STANDARD = 'Free Standard (2-3 Working Days)';

    /** The Standard free-delivery cost, which becomes an order's absorbed delivery estimate when it charged none. */
    protected function standardDeliveryCosts(string $cost): void
    {
        DB::table('catalog.free_delivery_shipping_costs')->where('delivery_type', 'Standard')->update(['cost' => $cost]);
    }

    /**
     * @param list<array{sku: string, total?: string, quantity?: int, title?: string}> $lines
     * @param array<string, string|null> $overrides shopwired.orders columns
     *
     * @return array{int, array<string, string>} the order's external id, and line id by SKU
     */
    protected function order(array $lines, array $overrides = []): array
    {
        $externalId = $this->nextShopwiredExternalId++;
        $orderId = (string) Str::uuid();
        $placedAt = $overrides['order_placed_at'] ?? '2026-11-01 10:00:00+00';

        DB::table('shopwired.orders')->insert(\array_merge([
            'id' => $orderId,
            'external_id' => $externalId,
            'reference' => $externalId - 2_100_000_000,
            'total' => '10.000000',
            'sub_total_net' => '10.000000',
            'shipping_total_net' => '5.000000',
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
            'order_placed_at' => $placedAt,
            'created_at' => $placedAt,
            'updated_at' => $placedAt,
        ], $overrides));

        $lineIds = [];
        foreach ($lines as $index => $line) {
            $lineId = (string) Str::uuid();
            $total = $line['total'] ?? '10.000000';
            DB::table('shopwired.order_products')->insert([
                'id' => $lineId,
                'order_id' => $orderId,
                'order_external_id' => $externalId,
                'external_id' => $index + 1,
                'title' => $line['title'] ?? 'Line ' . $line['sku'],
                'sku' => $line['sku'],
                'price' => $total, 'price_vat' => '0.000000', 'total' => $total, 'total_vat' => '0.000000',
                'original_price' => $total,
                'quantity' => $line['quantity'] ?? 1,
                'vat_rate' => '20.0',
                'created_at' => $placedAt,
                'updated_at' => $placedAt,
            ]);
            $lineIds[$line['sku']] = $lineId;
        }

        return [$externalId, $lineIds];
    }

    /** Gives an unlinked SKU a default supplier unit cost through the one stock item carrying it. */
    protected function supplierCost(string $sku, string $purchasePrice): void
    {
        $stockItemId = (string) Str::uuid();

        DB::table('linnworks.stock_items')->insert([
            'stock_item_id' => $stockItemId,
            'item_number' => $sku,
            'item_title' => 'Stock ' . $sku,
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        DB::table('linnworks.stock_item_suppliers')->insert([
            'id' => (string) Str::uuid(),
            'stock_item_id' => $stockItemId,
            'supplier_id' => (string) Str::uuid(),
            'supplier_name' => 'Supplier',
            'purchase_price' => $purchasePrice,
            'is_default' => true,
            'supplier_currency' => 'GBP',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);
    }
}
