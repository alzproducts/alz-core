<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Appends buyer_class to catalog.orders_view and catalog.customers_view. An order whose billing email classes as staff
 * or unknown takes its linked customer's class instead, unless that is unknown too.
 */
return new class extends Migration {
    /** Billing email classes that defer to the linked customer's email class. */
    private const array CUSTOMER_FALLBACK_CLASSES = ['staff', 'unknown'];

    /** The class of an email with no usable domain; a linked customer of this class does not replace the billing class. */
    private const string UNKNOWN_CLASS = 'unknown';

    public function up(): void
    {
        DB::statement($this->withValues(<<<'SQL'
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
                        'Sagepay Direct', 'Sagepay Form', 'Sagepay Hosted', 'ShopWired Payments', 'eBay'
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
                END AS absorbed_delivery_estimate,
                (
                    SELECT CASE
                        WHEN b.buyer_class IN ({CUSTOMER_FALLBACK_CLASSES}) THEN coalesce((
                            SELECT nullif(catalog.buyer_class_for_email(c.email), {UNKNOWN_CLASS})
                            FROM shopwired.customers c
                            WHERE c.external_id = orders_deduplicated.customer_id
                        ), b.buyer_class)
                        ELSE b.buyer_class
                    END
                    FROM (SELECT catalog.buyer_class_for_email(billing_email) AS buyer_class OFFSET 0) b
                ) AS buyer_class
            FROM shopwired.orders_deduplicated
            SQL));

        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.customers_view AS
            SELECT
                id,
                external_id,
                email,
                first_name,
                last_name,
                is_trade,
                is_active,
                shopwired_created_at AS created_at,
                catalog.buyer_class_for_email(email) AS buyer_class
            FROM shopwired.customers
            SQL);
    }

    public function down(): void
    {
        // intentional: forward-only, as 2026_12_07_200000; CREATE OR REPLACE VIEW cannot drop the appended column
        throw new RuntimeException(
            'Migration 2026_12_13_110001 is irreversible: roll back by shipping a new migration that recreates the views.',
        );
    }

    /** The SQL with each {NAME} replaced by the quoted value (or comma-separated quoted list) of the constant above. */
    private function withValues(string $sql): string
    {
        $values = [
            'CUSTOMER_FALLBACK_CLASSES' => self::CUSTOMER_FALLBACK_CLASSES,
            'UNKNOWN_CLASS' => [self::UNKNOWN_CLASS],
        ];
        $replacements = [];
        foreach ($values as $name => $list) {
            $quoted = array_map(static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'", $list);
            $replacements['{' . $name . '}'] = implode(', ', $quoted);
        }

        $sql = strtr($sql, $replacements);

        if (preg_match('/\{[A-Z_]+\}/', $sql, $unknown) === 1) {
            throw new LogicException("Unknown business value {$unknown[0]} in the buyer_class view SQL");
        }

        return $sql;
    }
};
