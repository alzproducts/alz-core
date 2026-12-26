-- value ACCOUNT_PAYMENT_TYPE = 'ACCOUNT'
-- value CHECKOUT_PAYMENT_TYPE = 'CHECKOUT'
-- value ACCOUNT_PAYMENT_METHODS = 'Admin Order', 'Offline', 'Credit'
-- value CHECKOUT_PAYMENT_METHODS = 'PayPal', 'Opayo Hosted', 'Opayo Direct', 'Opayo Form', 'Sagepay Direct', 'Sagepay Form', 'Sagepay Hosted', 'ShopWired Payments', 'eBay'
-- payment_method values, for an order synced before payment_method_raw was stored.
-- value ACCOUNT_STORED_METHODS = 'admin', 'credit', 'unknown'
-- value CHECKOUT_STORED_METHODS = 'card', 'paypal'
-- The Adhoc Shipping Charge products.
-- value SHIPPING_CHARGE_SKUS = '100324', '1005688'
-- An order whose billing email has one of these classes takes its linked customer's class instead.
-- value CUSTOMER_FALLBACK_CLASSES = 'staff', 'unknown'
-- The class of an email with no usable domain; a linked customer of this class does not replace the billing class.
-- value UNKNOWN_CLASS = 'unknown'
CREATE VIEW catalog.orders_view AS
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
        WHEN payment_method_raw IN ({ACCOUNT_PAYMENT_METHODS}) THEN {ACCOUNT_PAYMENT_TYPE}
        WHEN payment_method_raw IN ({CHECKOUT_PAYMENT_METHODS}) THEN {CHECKOUT_PAYMENT_TYPE}
        WHEN payment_method_raw IS NULL AND payment_method IN ({ACCOUNT_STORED_METHODS}) THEN {ACCOUNT_PAYMENT_TYPE}
        WHEN payment_method_raw IS NULL AND payment_method IN ({CHECKOUT_STORED_METHODS}) THEN {CHECKOUT_PAYMENT_TYPE}
    END AS payment_type,
    CASE
        WHEN shipping_total_net = 0 AND NOT EXISTS (
            SELECT 1
            FROM shopwired.order_products_resolved op
            WHERE op.order_external_id = orders_deduplicated.external_id
                AND op.sku IN ({SHIPPING_CHARGE_SKUS})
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
FROM shopwired.orders_deduplicated;

REVOKE ALL ON catalog.orders_view FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.orders_view TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.orders_view TO authenticated;
