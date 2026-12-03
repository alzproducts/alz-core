<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives `catalog.orders_view.absorbed_delivery_estimate` a zero for an order that charged delivery through an
 * Adhoc Shipping Charge line (SKU `100324` or `1005688`, override applied) (COR-429).
 *
 * Staff add such a line to a free-shipping order instead of a shipping charge, so the customer paid for delivery
 * and none was absorbed. Every other column and the free-delivery rule are unchanged from COR-424.
 *
 * @see 2026_12_03_400000_add_payment_type_and_absorbed_delivery_estimate_to_catalog_orders_view
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.orders_view AS
            SELECT
                id,
                external_id,
                reference,
                order_placed_at AS placed_at,
                total,
                status_id,
                status_name,
                status_type,
                status_sort_order,
                lifecycle_status,
                billing_email,
                billing_name,
                customer_id,
                CASE
                    WHEN payment_method_raw IN ('Admin Order', 'Offline', 'Credit') THEN 'ACCOUNT'
                    WHEN payment_method_raw IN (
                        'PayPal', 'Opayo Hosted', 'Opayo Direct', 'Opayo Form',
                        'Sagepay Direct', 'Sagepay Form', 'Sagepay Hosted', 'ShopWired Payments'
                    ) THEN 'CHECKOUT'
                    WHEN payment_method_raw IS NULL AND payment_method IN ('admin', 'credit', 'unknown') THEN 'ACCOUNT'
                    WHEN payment_method_raw IS NULL AND payment_method IN ('card', 'paypal') THEN 'CHECKOUT'
                END AS payment_type,
                CASE
                    WHEN shipping_total_net = 0 AND NOT EXISTS (
                        SELECT 1
                        FROM shopwired.order_products_resolved op
                        WHERE op.order_external_id = orders_deduplicated.external_id
                            AND op.sku IN ('100324', '1005688')
                    ) THEN (
                        SELECT f.cost
                        FROM catalog.free_delivery_shipping_costs f
                        WHERE f.delivery_type = CASE
                            WHEN shipping_method ILIKE '%express%' THEN 'Express'
                            ELSE 'Standard'
                        END
                    )
                    ELSE 0
                END AS absorbed_delivery_estimate
            FROM shopwired.orders_deduplicated
            SQL);
    }

    public function down(): void
    {
        // intentional: forward-only; CREATE OR REPLACE VIEW cannot restore the previous definition without this file's history
        throw new RuntimeException(
            'Migration 2026_12_03_600000 is irreversible: roll back by shipping a new migration that recreates the view.',
        );
    }
};
