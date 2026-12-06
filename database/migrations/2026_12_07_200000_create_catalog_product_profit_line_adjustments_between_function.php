<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the product profit report's returns and refunds. The line matching moves into
 * catalog.shopwired_linnworks_order_line_items_between, one row per matched Linnworks line, so the despatch cost and
 * the returns and refunds read one matching rule; catalog.shopwired_linnworks_order_lines_between aggregates it.
 *
 * @see 2026_12_05_300000_create_catalog_order_lines_and_line_costs_between_functions
 */
return new class extends Migration {
    private const string LINE_ITEMS = 'catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz)';

    private const string ORDER_LINES = 'catalog.shopwired_linnworks_order_lines_between(timestamptz, timestamptz)';

    private const string ADJUSTMENTS = 'catalog.product_profit_line_adjustments_between(timestamptz, timestamptz)';

    private const string MATCHING = <<<'SQL'
        range_references AS (
            SELECT DISTINCT o.reference
            FROM shopwired.orders o
            WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
        ),
        sales AS (
            SELECT s.external_id
            FROM (
                SELECT DISTINCT ON (o.reference) o.external_id, o.reference, o.order_placed_at
                FROM shopwired.orders o
                JOIN range_references rr ON rr.reference = o.reference
                ORDER BY o.reference,
                         CASE WHEN o.lifecycle_status IN ('cancelled', 'refunded') THEN 1 ELSE 0 END,
                         o.external_id DESC
            ) s
            WHERE s.order_placed_at >= placed_from AND s.order_placed_at < placed_before
        ),
        line AS (
            SELECT op.id, op.order_external_id, op.sku
            FROM sales s
            JOIN shopwired.order_products_resolved op ON op.order_external_id = s.external_id
        ),
        stock_item AS (
            SELECT lower(stock_item_id) AS stock_item_id, array_agg(item_number) AS item_numbers
            FROM linnworks.stock_items
            GROUP BY lower(stock_item_id)
        )
        SQL;

    public function up(): void
    {
        $matching = self::MATCHING;

        // intentional: an unmatched line keeps one row with a NULL item, so the aggregate keeps every line.
        DB::statement(<<<SQL
            CREATE FUNCTION catalog.shopwired_linnworks_order_line_items_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                linnworks_order_item_row_id uuid,
                stock_item_id text,
                quantity integer,
                despatch_unit_cost numeric
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS \$fn\$
            WITH
            {$matching},
            matched AS (
                SELECT l.id AS shopwired_order_line_id, c.row_id, lower(c.stock_item_id::text) AS stock_item_id, c.quantity, c.despatch_unit_cost
                FROM line l
                JOIN catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
                    ON r.shopwired_order_external_id = l.order_external_id
                    AND r.link_type IN ('direct', 'split', 'merged')
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = r.linnworks_order_id
                LEFT JOIN stock_item si ON si.stock_item_id = lower(c.stock_item_id::text)
                WHERE l.sku <> ''
                    AND (l.sku IN (c.sku, c.channel_sku, c.item_number) OR l.sku = ANY (si.item_numbers))
            )
            SELECT l.id, m.row_id, m.stock_item_id, m.quantity, m.despatch_unit_cost
            FROM line l
            LEFT JOIN matched m ON m.shopwired_order_line_id = l.id
            \$fn\$
            SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_order_lines_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                despatch_unit_cost numeric,
                stock_item_id text
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS $fn$
            SELECT
                i.shopwired_order_line_id,
                sum(i.despatch_unit_cost * i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0)
                    / NULLIF(sum(i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0), 0),
                CASE WHEN count(DISTINCT i.stock_item_id) = 1 THEN min(i.stock_item_id) END
            FROM catalog.shopwired_linnworks_order_line_items_between(placed_from, placed_before) i
            GROUP BY i.shopwired_order_line_id
            $fn$
            SQL);

        // intentional: a Linnworks line matched by several ShopWired lines shares its returned units out in line id
        // order, each line taking up to its quantity, and its refunds in proportion to quantity.
        DB::statement(<<<'SQL'
            CREATE FUNCTION catalog.product_profit_line_adjustments_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                returned_units integer,
                refunds numeric
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS $fn$
            WITH
            pair AS MATERIALIZED (
                SELECT
                    p.shopwired_order_line_id,
                    p.linnworks_order_item_row_id AS row_id,
                    op.quantity,
                    coalesce(op.vat_rate, oi.tax_rate, 0) AS vat_rate,
                    sum(op.quantity) OVER item_lines AS item_line_quantity,
                    count(*) OVER item_lines AS item_line_count,
                    coalesce(sum(op.quantity) OVER earlier_item_lines, 0) AS earlier_line_quantity
                FROM catalog.shopwired_linnworks_order_line_items_between(placed_from, placed_before) p
                JOIN shopwired.order_products_resolved op ON op.id = p.shopwired_order_line_id
                LEFT JOIN linnworks.order_items oi ON oi.row_id = p.linnworks_order_item_row_id
                WHERE p.linnworks_order_item_row_id IS NOT NULL
                WINDOW
                    item_lines AS (PARTITION BY p.linnworks_order_item_row_id),
                    earlier_item_lines AS (
                        PARTITION BY p.linnworks_order_item_row_id ORDER BY p.shopwired_order_line_id
                        ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                    )
            ),
            counted_return AS (
                SELECT rt.fk_order_item_row_id AS row_id, rt.return_qty, rt.fk_refund_row_id
                FROM linnworks.order_returns rt
                WHERE rt.actioned
                    AND NOT rt.b_logical_delete
                    AND rt.row_type IN ('RETURN', 'RETURNREFUND', 'EXCHANGE', '0', '1')
            ),
            item_return AS (
                SELECT rt.row_id, sum(rt.return_qty) AS units
                FROM counted_return rt
                WHERE rt.row_id IN (SELECT row_id FROM pair)
                GROUP BY rt.row_id
            ),
            item_refund AS (
                SELECT rf.fk_order_item_id AS row_id, sum(rf.amount) AS amount
                FROM linnworks.order_refunds rf
                WHERE rf.actioned
                    AND rf.fk_order_item_id IN (SELECT row_id FROM pair)
                    AND NOT EXISTS (SELECT 1 FROM counted_return rt WHERE rt.fk_refund_row_id = rf.pk_refund_row_id)
                GROUP BY rf.fk_order_item_id
            ),
            share AS (
                SELECT
                    p.shopwired_order_line_id,
                    p.quantity,
                    least(p.quantity, greatest(0, coalesce(rt.units, 0) - p.earlier_line_quantity)) AS returned_units,
                    coalesce(rf.amount, 0)
                        * CASE
                            WHEN p.item_line_quantity > 0 THEN p.quantity::numeric / p.item_line_quantity
                            ELSE 1.0 / p.item_line_count
                        END
                        / (1 + p.vat_rate / 100) AS refunds
                FROM pair p
                LEFT JOIN item_return rt ON rt.row_id = p.row_id
                LEFT JOIN item_refund rf ON rf.row_id = p.row_id
                WHERE rt.row_id IS NOT NULL OR rf.row_id IS NOT NULL
            )
            SELECT shopwired_order_line_id, least(max(quantity), sum(returned_units))::integer, sum(refunds)
            FROM share
            GROUP BY shopwired_order_line_id
            $fn$
            SQL);

        foreach ([self::LINE_ITEMS, self::ADJUSTMENTS] as $function) {
            DB::statement('ALTER FUNCTION ' . $function . ' OWNER TO postgres');
            DB::statement('REVOKE ALL ON FUNCTION ' . $function . ' FROM PUBLIC, anon');
            DB::statement('GRANT EXECUTE ON FUNCTION ' . $function . ' TO authenticated, service_role');
        }

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz) IS
            'One row per line of a surviving ShopWired order placed in range and each Linnworks line it matches: a '
            'line of its direct, split or merged related orders whose sku, channel_sku or item_number equals its SKU, '
            'or whose own stock item''s item_number does. A line with no match has one row with NULL Linnworks columns.'
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.product_profit_line_adjustments_between(timestamptz, timestamptz) IS
            'One row per ShopWired line placed in range with an actioned Linnworks return or line refund on a matched '
            'Linnworks line. returned_units: units of actioned, undeleted RETURN, RETURNREFUND, EXCHANGE, 0 and 1 '
            'returns, capped at the line quantity. refunds (net of VAT at the line''s rate): actioned refunds on the '
            'Linnworks line not linked to such a return.'
            SQL);
    }

    public function down(): void
    {
        $matching = self::MATCHING;

        DB::statement('DROP FUNCTION ' . self::ADJUSTMENTS);

        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_order_lines_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                despatch_unit_cost numeric,
                stock_item_id text
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS \$fn\$
            WITH
            {$matching},
            matched AS (
                SELECT
                    l.id AS shopwired_order_line_id,
                    sum(c.despatch_unit_cost * c.quantity)
                        FILTER (WHERE c.despatch_unit_cost IS NOT NULL AND c.quantity > 0) AS costed_value,
                    sum(c.quantity)
                        FILTER (WHERE c.despatch_unit_cost IS NOT NULL AND c.quantity > 0) AS costed_quantity,
                    CASE WHEN count(DISTINCT lower(c.stock_item_id::text)) = 1
                        THEN min(lower(c.stock_item_id::text))
                    END AS stock_item_id
                FROM line l
                JOIN catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
                    ON r.shopwired_order_external_id = l.order_external_id
                    AND r.link_type IN ('direct', 'split', 'merged')
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = r.linnworks_order_id
                LEFT JOIN stock_item si ON si.stock_item_id = lower(c.stock_item_id::text)
                WHERE l.sku <> ''
                    AND (l.sku IN (c.sku, c.channel_sku, c.item_number) OR l.sku = ANY (si.item_numbers))
                GROUP BY l.id
            )
            SELECT
                l.id AS shopwired_order_line_id,
                m.costed_value / NULLIF(m.costed_quantity, 0) AS despatch_unit_cost,
                m.stock_item_id
            FROM line l
            LEFT JOIN matched m ON m.shopwired_order_line_id = l.id
            \$fn\$
            SQL);

        DB::statement('DROP FUNCTION ' . self::LINE_ITEMS);
    }
};
