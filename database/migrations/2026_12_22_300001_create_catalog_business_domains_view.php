<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** One row per company email domain that buys from us, for readers with no access to email addresses. */
return new class extends Migration {
    /** An allow-list, so a class added later stays hidden until it is added here. */
    private const array SHOWN_CLASSES = ['business', 'trade'];

    /** As catalog.orders_view: a billing email of these classes takes its linked customer's email instead. */
    private const array CUSTOMER_FALLBACK_CLASSES = ['staff', 'unknown'];

    /** The class of an email with no usable domain; a linked customer of this class does not replace the billing email. */
    private const string UNKNOWN_CLASS = 'unknown';

    /** As catalog.buyer_class_for_email: captures the domain of a lower-cased, trimmed email. */
    private const string EMAIL_DOMAIN_PATTERN = '^[^@[:space:]]+@([a-z0-9-]+(?:\\.[a-z0-9-]+)+)$';

    /** Makes a bare domain an address that catalog.buyer_class_for_email accepts. */
    private const string PLACEHOLDER_MAILBOX = 'any@';

    /** A domain with fewer buyer emails can be a family surname, so it needs FEW_BUYERS_MINIMUM_SPEND_INC_VAT to show. */
    private const string ALWAYS_SHOWN_MINIMUM_BUYERS = '2';

    /** Lifetime spend including VAT. */
    private const string FEW_BUYERS_MINIMUM_SPEND_INC_VAT = '500';

    private const array EXCLUDED_ORDER_STATUSES = ['cancelled', 'refunded'];

    private const array SHIPPING_CHARGE_SKUS = ['100324', '1005688'];

    private const string RECENT_PERIOD = '12 months';

    private const string TIME_ZONE = 'Europe/London';

    public function up(): void
    {
        // intentional: MATERIALIZED classifies each distinct domain once; per order, the classifier exceeds the agent
        // read role's statement timeout. security_barrier stops a reader's failing cast from printing a domain the
        // last WHERE hides.
        DB::statement($this->withValues(<<<'SQL'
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
            WHERE s.buyer_count >= {ALWAYS_SHOWN_MINIMUM_BUYERS} OR s.total_inc_vat >= {FEW_BUYERS_MINIMUM_SPEND_INC_VAT}
            SQL));

        DB::statement($this->withValues(<<<'SQL'
            COMMENT ON VIEW catalog.business_domains_view IS
            'One row per email domain classed business or trade, never an email address. Orders follow the '
            'catalog.orders_view buyer_class rule (a staff or unusable billing email takes the linked customer''s) and '
            'leave out cancelled and refunded ones; lines leave out the shipping-charge SKUs. A domain with fewer than '
            '{ALWAYS_SHOWN_MINIMUM_BUYERS:raw} buyer emails and lifetime spend under £{FEW_BUYERS_MINIMUM_SPEND_INC_VAT:raw} including VAT is left out, as it may be a family surname; if a '
            'shown domain belongs to a private person, add a personal rule to catalog.buyer_class_rules. Dates are London '
            'dates. The top product has the highest line spend net of VAT, with its latest title.'
            SQL));

        // intentional: the catalog default privileges grant authenticated SELECT; only the agent read role reads this view.
        DB::statement('REVOKE ALL ON catalog.business_domains_view FROM authenticated, anon');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.business_domains_view');
    }

    /** The SQL with each {NAME} replaced by the quoted value (or comma-separated quoted list) of the constant above. */
    private function withValues(string $sql): string
    {
        $values = [
            'SHOWN_CLASSES' => self::SHOWN_CLASSES,
            'CUSTOMER_FALLBACK_CLASSES' => self::CUSTOMER_FALLBACK_CLASSES,
            'UNKNOWN_CLASS' => [self::UNKNOWN_CLASS],
            'EMAIL_DOMAIN_PATTERN' => [self::EMAIL_DOMAIN_PATTERN],
            'PLACEHOLDER_MAILBOX' => [self::PLACEHOLDER_MAILBOX],
            'ALWAYS_SHOWN_MINIMUM_BUYERS' => [self::ALWAYS_SHOWN_MINIMUM_BUYERS],
            'FEW_BUYERS_MINIMUM_SPEND_INC_VAT' => [self::FEW_BUYERS_MINIMUM_SPEND_INC_VAT],
            'EXCLUDED_ORDER_STATUSES' => self::EXCLUDED_ORDER_STATUSES,
            'SHIPPING_CHARGE_SKUS' => self::SHIPPING_CHARGE_SKUS,
            'RECENT_PERIOD' => [self::RECENT_PERIOD],
            'TIME_ZONE' => [self::TIME_ZONE],
        ];
        $replacements = [
            '{ALWAYS_SHOWN_MINIMUM_BUYERS:raw}' => self::ALWAYS_SHOWN_MINIMUM_BUYERS,
            '{FEW_BUYERS_MINIMUM_SPEND_INC_VAT:raw}' => self::FEW_BUYERS_MINIMUM_SPEND_INC_VAT,
        ];
        foreach ($values as $name => $list) {
            $quoted = array_map(static fn(string $value): string => "'" . str_replace("'", "''", $value) . "'", $list);
            $replacements['{' . $name . '}'] = implode(', ', $quoted);
        }

        $sql = strtr($sql, $replacements);

        if (preg_match('/\{[A-Z_]+(?::raw)?\}/', $sql, $unknown) === 1) {
            throw new LogicException("Unknown business value {$unknown[0]} in the business_domains_view SQL");
        }

        return $sql;
    }
};
