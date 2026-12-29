-- intentional: MATERIALIZED classifies each distinct domain once; per order, the classifier exceeds the agent read
-- role's statement timeout. security_barrier stops a reader's failing cast from printing a domain the last WHERE
-- hides.
-- An allow-list, so a class added later stays hidden until it is added here.
-- value SHOWN_CLASSES = 'business', 'trade'
-- As catalog.orders_view: a billing email of these classes takes its linked customer's email instead.
-- value CUSTOMER_FALLBACK_CLASSES = 'staff', 'unknown'
-- The class of an email with no usable domain; a linked customer of this class does not replace the billing email.
-- value UNKNOWN_CLASS = 'unknown'
-- As catalog.buyer_class_for_email: captures the domain of a lower-cased, trimmed email.
-- value EMAIL_DOMAIN_PATTERN = '^[^@[:space:]]+@([a-z0-9-]+(?:\.[a-z0-9-]+)+)$'
-- Makes a bare domain an address that catalog.buyer_class_for_email accepts.
-- value PLACEHOLDER_MAILBOX = 'any@'
-- A domain with fewer buyer emails can be a family surname, so it needs FEW_BUYERS_MINIMUM_SPEND_INC_VAT to show.
-- value ALWAYS_SHOWN_MINIMUM_BUYERS = 2
-- Lifetime spend including VAT.
-- value FEW_BUYERS_MINIMUM_SPEND_INC_VAT = 500
-- value EXCLUDED_ORDER_STATUSES = 'cancelled', 'refunded'
-- value SHIPPING_CHARGE_SKUS = '100324', '1005688'
-- value RECENT_PERIOD = '12 months'
-- value TIME_ZONE = 'Europe/London'
CREATE VIEW catalog.business_domains_view WITH (security_barrier = true) AS
WITH
placed_order AS MATERIALIZED (
    SELECT
        o.external_id,
        o.total,
        o.order_placed_at,
        b.email AS billing_email,
        substring(b.email FROM {EMAIL_DOMAIN_PATTERN}) AS billing_domain,
        cu.email AS customer_email,
        substring(cu.email FROM {EMAIL_DOMAIN_PATTERN}) AS customer_domain
    FROM shopwired.orders_deduplicated o
    CROSS JOIN LATERAL (SELECT lower(btrim(o.billing_email)) AS email) b
    LEFT JOIN (
        SELECT external_id, lower(btrim(email)) AS email
        FROM shopwired.customers
    ) cu ON cu.external_id = o.customer_id
    WHERE o.lifecycle_status NOT IN ({EXCLUDED_ORDER_STATUSES})
),
domain_class AS MATERIALIZED (
    SELECT d.domain, catalog.buyer_class_for_email({PLACEHOLDER_MAILBOX} || d.domain) AS buyer_class
    FROM (
        SELECT billing_domain AS domain FROM placed_order WHERE billing_domain IS NOT NULL
        UNION
        SELECT customer_domain FROM placed_order WHERE customer_domain IS NOT NULL
    ) d
),
domain_order AS MATERIALIZED (
    SELECT
        p.external_id,
        p.total,
        p.order_placed_at,
        (p.order_placed_at AT TIME ZONE {TIME_ZONE})::date AS placed_on,
        e.email,
        e.domain,
        e.buyer_class
    FROM placed_order p
    LEFT JOIN domain_class bc ON bc.domain = p.billing_domain
    LEFT JOIN domain_class cc ON cc.domain = p.customer_domain
    CROSS JOIN LATERAL (
        SELECT coalesce(bc.buyer_class, {UNKNOWN_CLASS}) IN ({CUSTOMER_FALLBACK_CLASSES})
            AND coalesce(cc.buyer_class, {UNKNOWN_CLASS}) <> {UNKNOWN_CLASS} AS from_customer
    ) f
    CROSS JOIN LATERAL (
        SELECT
            CASE WHEN f.from_customer THEN p.customer_email ELSE p.billing_email END AS email,
            CASE WHEN f.from_customer THEN p.customer_domain ELSE p.billing_domain END AS domain,
            CASE WHEN f.from_customer THEN cc.buyer_class ELSE bc.buyer_class END AS buyer_class
    ) e
    WHERE e.buyer_class IN ({SHOWN_CLASSES})
),
order_summary AS (
    SELECT
        g.domain,
        g.buyer_class,
        count(*) AS order_count,
        sum(g.total) AS total_inc_vat,
        min(g.placed_on) AS first_order_on,
        max(g.placed_on) AS last_order_on,
        count(*) FILTER (WHERE g.is_recent) AS order_count_last_12_months,
        coalesce(sum(g.total) FILTER (WHERE g.is_recent), 0) AS total_inc_vat_last_12_months,
        percentile_cont(0.5) WITHIN GROUP (ORDER BY g.days_since_previous) AS median_days_between_orders,
        count(DISTINCT g.email) AS buyer_count
    FROM (
        SELECT
            o.*,
            o.order_placed_at >= now() - {RECENT_PERIOD}::interval AS is_recent,
            o.placed_on - lag(o.placed_on) OVER (PARTITION BY o.domain ORDER BY o.placed_on) AS days_since_previous
        FROM domain_order o
    ) g
    GROUP BY g.domain, g.buyer_class
),
domain_product AS MATERIALIZED (
    SELECT
        o.domain,
        op.sku,
        count(*) AS line_count,
        sum(op.quantity) AS unit_count,
        sum(op.total) AS spend,
        (array_agg(op.title ORDER BY o.order_placed_at DESC, op.id))[1] AS latest_title
    FROM domain_order o
    JOIN shopwired.order_products_resolved op ON op.order_external_id = o.external_id
    WHERE op.sku NOT IN ({SHIPPING_CHARGE_SKUS})
    GROUP BY o.domain, op.sku
),
product_summary AS (
    SELECT
        domain,
        sum(line_count) AS line_count,
        sum(unit_count) AS unit_count,
        count(*) FILTER (WHERE sku <> '') AS distinct_product_count
    FROM domain_product
    GROUP BY domain
),
top_product AS (
    SELECT DISTINCT ON (domain) domain, sku, latest_title
    FROM domain_product
    WHERE sku <> ''
    ORDER BY domain, spend DESC, sku
)
SELECT
    s.domain,
    s.buyer_class,
    s.order_count,
    round(s.total_inc_vat, 2) AS total_inc_vat,
    round(s.total_inc_vat / s.order_count, 2) AS average_order_inc_vat,
    s.first_order_on,
    s.last_order_on,
    s.order_count_last_12_months,
    round(s.total_inc_vat_last_12_months, 2) AS total_inc_vat_last_12_months,
    s.median_days_between_orders,
    s.buyer_count,
    coalesce(p.line_count, 0)::bigint AS line_count,
    coalesce(p.unit_count, 0)::bigint AS unit_count,
    coalesce(p.distinct_product_count, 0) AS distinct_product_count,
    t.sku AS top_product_sku,
    t.latest_title AS top_product_title
FROM order_summary s
LEFT JOIN product_summary p ON p.domain = s.domain
LEFT JOIN top_product t ON t.domain = s.domain
WHERE s.buyer_count >= '{ALWAYS_SHOWN_MINIMUM_BUYERS}' OR s.total_inc_vat >= '{FEW_BUYERS_MINIMUM_SPEND_INC_VAT}';

COMMENT ON VIEW catalog.business_domains_view IS
'One row per email domain classed business or trade, never an email address. Orders follow the '
'catalog.orders_view buyer_class rule (a staff or unusable billing email takes the linked customer''s) and '
'leave out cancelled and refunded ones; lines leave out the shipping-charge SKUs. A domain with fewer than '
'{ALWAYS_SHOWN_MINIMUM_BUYERS} buyer emails and lifetime spend under £{FEW_BUYERS_MINIMUM_SPEND_INC_VAT} including VAT is left out, as it may be a family surname; if a '
'shown domain belongs to a private person, add a personal rule to catalog.buyer_class_rules. Dates are London '
'dates. The top product has the highest line spend net of VAT, with its latest title.';

-- intentional: the catalog default privileges grant authenticated SELECT; only the agent read role reads this view.
REVOKE ALL ON catalog.business_domains_view FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.business_domains_view TO service_role;
