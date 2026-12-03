<?php

declare(strict_types=1);

use App\Domain\QuickBooks\OrderSync\Enums\DocType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds `payment_type` and `absorbed_delivery_estimate` to `catalog.orders_view` (COR-424).
 *
 * `payment_type` mirrors `DocType::forPaymentMethod()`: `ACCOUNT` where it returns an invoice, else `CHECKOUT`.
 * Orders stored before `payment_method_raw` existed fall back to the grouped `payment_method`.
 * `absorbed_delivery_estimate` is the free-delivery rate for an order shipped free (`shipping_total_net = 0`):
 * Express when `shipping_method` names an Express service, else Standard, rates read from
 * `catalog.free_delivery_shipping_costs`.
 *
 * @see DocType
 * @see 2026_04_17_000001_create_catalog_orders_view - original columns kept in order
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
                    WHEN shipping_total_net = 0 THEN (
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
        // intentional: forward-only; CREATE OR REPLACE VIEW cannot drop columns and DROP VIEW would break dependents
        throw new RuntimeException(
            'Migration 2026_12_03_400000 is irreversible: CREATE OR REPLACE VIEW cannot drop the new columns from catalog.orders_view.',
        );
    }
};
