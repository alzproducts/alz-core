<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Splits the product profit lines' sale rules from their costs: catalog.product_profit_sale_lines holds the rows and
 * absorbed delivery estimate with no cost, so the report can join it to costs ranged on its own placed bounds.
 * catalog.product_profit_lines keeps its columns as that view joined to the full-history costs.
 *
 * @see 2026_12_04_100000_create_catalog_product_profit_lines_view
 */
return new class extends Migration {
    public function up(): void
    {
        // intentional: placed_at and payment_type are per order, so partitioning on them changes no sum but lets
        // filters on them reach the line scan.
        DB::statement(<<<'SQL'
            CREATE VIEW catalog.product_profit_sale_lines AS
            WITH
            line AS (
                SELECT
                    op.id,
                    o.external_id AS order_external_id,
                    o.placed_at,
                    o.payment_type,
                    o.absorbed_delivery_estimate AS order_absorbed_delivery_estimate,
                    op.sku,
                    op.title,
                    op.quantity,
                    op.total,
                    sum(op.total) OVER order_rows AS order_total,
                    sum(op.quantity) OVER order_rows AS order_quantity
                FROM catalog.orders_view o
                JOIN shopwired.order_products_resolved op ON op.order_external_id = o.external_id
                WHERE o.lifecycle_status NOT IN ('cancelled', 'refunded')
                    AND op.sku NOT IN ('100324', '1005688')
                    AND op.external_id IS NOT NULL
                WINDOW order_rows AS (PARTITION BY o.external_id, o.placed_at, o.payment_type)
            )
            SELECT
                l.id AS shopwired_order_line_id,
                l.order_external_id,
                l.placed_at,
                l.sku,
                l.title,
                l.quantity,
                l.total AS net_sales,
                CASE
                    WHEN l.order_total <> 0 THEN l.order_absorbed_delivery_estimate * l.total / l.order_total
                    ELSE l.order_absorbed_delivery_estimate * l.quantity / nullif(l.order_quantity, 0)
                END AS absorbed_delivery_estimate,
                l.payment_type
            FROM line l
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.product_profit_sale_lines IS
            'One row per line of a catalog.orders_view order that is neither cancelled nor refunded, excluding the '
            'Adhoc Shipping Charge SKUs 100324 and 1005688 and lines with no ShopWired product id, with no cost. All '
            'money is net of VAT. absorbed_delivery_estimate: the order''s estimate split across its rows here by '
            'total, or by quantity when the totals sum to zero.'
            SQL);

        // intentional: the catalog default privileges grant authenticated SELECT; the report is staff-only, enforced by its route.
        DB::statement('REVOKE ALL ON catalog.product_profit_sale_lines FROM authenticated, anon');

        // intentional: MATERIALIZED fences the cost side, or the planner's one-row estimate for the link view picks a
        // nested loop that re-runs it per line.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.product_profit_lines AS
            WITH
            cost AS MATERIALIZED (
                SELECT shopwired_order_line_id, unit_cost, cost_source
                FROM catalog.order_line_costs
            )
            SELECT
                s.shopwired_order_line_id,
                s.order_external_id,
                s.placed_at,
                s.sku,
                s.title,
                s.quantity,
                s.net_sales,
                c.unit_cost,
                c.cost_source,
                s.absorbed_delivery_estimate,
                s.payment_type
            FROM catalog.product_profit_sale_lines s
            LEFT JOIN cost c ON c.shopwired_order_line_id = s.shopwired_order_line_id
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.product_profit_lines AS
            WITH
            cost AS MATERIALIZED (
                SELECT shopwired_order_line_id, unit_cost, cost_source
                FROM catalog.order_line_costs
            ),
            line AS (
                SELECT
                    op.id,
                    o.external_id AS order_external_id,
                    o.placed_at,
                    o.payment_type,
                    o.absorbed_delivery_estimate AS order_absorbed_delivery_estimate,
                    op.sku,
                    op.title,
                    op.quantity,
                    op.total,
                    sum(op.total) OVER order_rows AS order_total,
                    sum(op.quantity) OVER order_rows AS order_quantity
                FROM catalog.orders_view o
                JOIN shopwired.order_products_resolved op ON op.order_external_id = o.external_id
                WHERE o.lifecycle_status NOT IN ('cancelled', 'refunded')
                    AND op.sku NOT IN ('100324', '1005688')
                    AND op.external_id IS NOT NULL
                WINDOW order_rows AS (PARTITION BY o.external_id, o.placed_at, o.payment_type)
            )
            SELECT
                l.id AS shopwired_order_line_id,
                l.order_external_id,
                l.placed_at,
                l.sku,
                l.title,
                l.quantity,
                l.total AS net_sales,
                c.unit_cost,
                c.cost_source,
                CASE
                    WHEN l.order_total <> 0 THEN l.order_absorbed_delivery_estimate * l.total / l.order_total
                    ELSE l.order_absorbed_delivery_estimate * l.quantity / nullif(l.order_quantity, 0)
                END AS absorbed_delivery_estimate,
                l.payment_type
            FROM line l
            LEFT JOIN cost c ON c.shopwired_order_line_id = l.id
            SQL);

        DB::statement('DROP VIEW catalog.product_profit_sale_lines');
    }
};
