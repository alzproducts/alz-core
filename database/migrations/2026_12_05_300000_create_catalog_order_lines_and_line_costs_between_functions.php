<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Moves the order-line matching and line-cost rules into functions ranged on the ShopWired order's placement, reading
 * the ranged related-orders function rather than any view; both views become their unbounded wrappers.
 *
 * @see 2026_12_03_400000_create_catalog_shopwired_linnworks_order_lines_view
 * @see 2026_12_03_700000_create_catalog_order_line_costs_view
 */
return new class extends Migration {
    private const string ORDER_LINES = 'catalog.shopwired_linnworks_order_lines_between(timestamptz, timestamptz)';

    private const string LINE_COSTS = 'catalog.order_line_costs_between(timestamptz, timestamptz)';

    public function up(): void
    {
        // intentional: the expressions copy the views' forms — numeric keeps the scale of the expression that made it.
        // intentional: deduplication covers only references with a copy in range, as the related-orders function does.
        DB::statement(<<<'SQL'
            CREATE FUNCTION catalog.shopwired_linnworks_order_lines_between(placed_from timestamptz, placed_before timestamptz)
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
            WITH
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
            ),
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
            $fn$
            SQL);

        DB::statement(<<<'SQL'
            CREATE FUNCTION catalog.order_line_costs_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                unit_cost numeric,
                cost_source text
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS $fn$
            WITH
            line AS (
                SELECT op.id, op.sku
                FROM shopwired.orders o
                JOIN shopwired.order_products_resolved op ON op.order_id = o.id
                WHERE o.order_placed_at >= placed_from AND o.order_placed_at < placed_before
            ),
            default_supplier_cost AS (
                SELECT DISTINCT ON (lower(stock_item_id))
                    lower(stock_item_id) AS stock_item_id,
                    CASE
                        WHEN purchase_price > 0 AND coalesce(nullif(supplier_currency, ''), 'GBP') = 'GBP'
                            THEN purchase_price
                    END AS unit_cost
                FROM linnworks.stock_item_suppliers
                WHERE is_default
                ORDER BY lower(stock_item_id), supplier_id, updated_at DESC, id
            ),
            sku_stock_item AS (
                SELECT item_number, min(lower(stock_item_id)) AS stock_item_id
                FROM linnworks.stock_items
                WHERE item_number <> ''
                GROUP BY item_number
                HAVING count(DISTINCT lower(stock_item_id)) = 1
            ),
            costed AS (
                SELECT
                    l.*,
                    CASE WHEN l.sku <> '1005684' THEN lk.despatch_unit_cost END AS despatch_cost,
                    CASE WHEN l.sku <> '1005684' THEN coalesce(linked.unit_cost, by_sku.unit_cost) END AS supplier_cost
                FROM line l
                LEFT JOIN catalog.shopwired_linnworks_order_lines_between(placed_from, placed_before) lk
                    ON lk.shopwired_order_line_id = l.id
                LEFT JOIN default_supplier_cost linked ON linked.stock_item_id = lk.stock_item_id
                LEFT JOIN sku_stock_item ssi ON lk.stock_item_id IS NULL AND ssi.item_number = l.sku
                LEFT JOIN default_supplier_cost by_sku ON by_sku.stock_item_id = ssi.stock_item_id
            )
            SELECT
                id AS shopwired_order_line_id,
                coalesce(despatch_cost, supplier_cost) AS unit_cost,
                CASE
                    WHEN sku = '1005684' THEN 'custom_product'
                    WHEN despatch_cost IS NOT NULL THEN 'linnworks_despatch'
                    WHEN supplier_cost IS NOT NULL THEN 'default_supplier'
                END AS cost_source
            FROM costed
            $fn$
            SQL);

        foreach ([self::ORDER_LINES, self::LINE_COSTS] as $function) {
            DB::statement('ALTER FUNCTION ' . $function . ' OWNER TO postgres');
            DB::statement('REVOKE ALL ON FUNCTION ' . $function . ' FROM PUBLIC, anon');
            DB::statement('GRANT EXECUTE ON FUNCTION ' . $function . ' TO authenticated, service_role');
        }

        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.shopwired_linnworks_order_lines AS
            SELECT shopwired_order_line_id, despatch_unit_cost, stock_item_id
            FROM catalog.shopwired_linnworks_order_lines_between('-infinity', 'infinity')
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.shopwired_linnworks_order_lines IS
            'One row per line of a surviving ShopWired order. A line matches the Linnworks lines of its direct, split '
            'and merged related orders whose sku, channel_sku or item_number equals its SKU, or whose own stock item''s '
            'item_number does. despatch_unit_cost: quantity-weighted average of the matched lines'' non-null despatch '
            'unit cost over quantities above zero, NULL when none. stock_item_id: the matched stock item, lower-cased, '
            'only when exactly one matched, otherwise NULL. Wraps catalog.shopwired_linnworks_order_lines_between.'
            SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.order_line_costs AS
            SELECT shopwired_order_line_id, unit_cost, cost_source
            FROM catalog.order_line_costs_between('-infinity', 'infinity')
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.order_line_costs IS
            'One row per shopwired.order_products_resolved line, with no order or line filters. unit_cost (net of VAT): '
            'the Linnworks despatch cost, else the default supplier cost of the linked stock item, else (no linked '
            'stock item) that of the one stock item whose item_number is the SKU; NULL for the custom product 1005684 '
            'and for lines with no cost. cost_source names it: linnworks_despatch, default_supplier, custom_product or '
            'NULL. Wraps catalog.order_line_costs_between.'
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.order_line_costs AS
            WITH
            line AS (
                SELECT id, sku
                FROM shopwired.order_products_resolved
            ),
            default_supplier_cost AS (
                SELECT DISTINCT ON (lower(stock_item_id))
                    lower(stock_item_id) AS stock_item_id,
                    CASE
                        WHEN purchase_price > 0 AND coalesce(nullif(supplier_currency, ''), 'GBP') = 'GBP'
                            THEN purchase_price
                    END AS unit_cost
                FROM linnworks.stock_item_suppliers
                WHERE is_default
                ORDER BY lower(stock_item_id), supplier_id, updated_at DESC, id
            ),
            sku_stock_item AS (
                SELECT item_number, min(lower(stock_item_id)) AS stock_item_id
                FROM linnworks.stock_items
                WHERE item_number <> ''
                GROUP BY item_number
                HAVING count(DISTINCT lower(stock_item_id)) = 1
            ),
            costed AS (
                SELECT
                    l.*,
                    CASE WHEN l.sku <> '1005684' THEN lk.despatch_unit_cost END AS despatch_cost,
                    CASE WHEN l.sku <> '1005684' THEN coalesce(linked.unit_cost, by_sku.unit_cost) END AS supplier_cost
                FROM line l
                LEFT JOIN catalog.shopwired_linnworks_order_lines lk ON lk.shopwired_order_line_id = l.id
                LEFT JOIN default_supplier_cost linked ON linked.stock_item_id = lk.stock_item_id
                LEFT JOIN sku_stock_item ssi ON lk.stock_item_id IS NULL AND ssi.item_number = l.sku
                LEFT JOIN default_supplier_cost by_sku ON by_sku.stock_item_id = ssi.stock_item_id
            )
            SELECT
                id AS shopwired_order_line_id,
                coalesce(despatch_cost, supplier_cost) AS unit_cost,
                CASE
                    WHEN sku = '1005684' THEN 'custom_product'
                    WHEN despatch_cost IS NOT NULL THEN 'linnworks_despatch'
                    WHEN supplier_cost IS NOT NULL THEN 'default_supplier'
                END AS cost_source
            FROM costed
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.order_line_costs IS
            'One row per shopwired.order_products_resolved line, with no order or line filters. unit_cost (net of VAT): '
            'the Linnworks despatch cost, else the default supplier cost of the linked stock item, else (no linked '
            'stock item) that of the one stock item whose item_number is the SKU; NULL for the custom product 1005684 '
            'and for lines with no cost. cost_source names it: linnworks_despatch, default_supplier, custom_product or '
            'NULL.'
            SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.shopwired_linnworks_order_lines AS
            WITH
            line AS (
                SELECT op.id, op.order_external_id, op.sku
                FROM shopwired.orders_deduplicated s
                JOIN shopwired.order_products_resolved op ON op.order_external_id = s.external_id
            ),
            stock_item AS (
                SELECT lower(stock_item_id) AS stock_item_id, array_agg(item_number) AS item_numbers
                FROM linnworks.stock_items
                GROUP BY lower(stock_item_id)
            ),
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
                JOIN catalog.shopwired_linnworks_related_orders r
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
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.shopwired_linnworks_order_lines IS
            'One row per line of a surviving ShopWired order. A line matches the Linnworks lines of its direct, split '
            'and merged related orders whose sku, channel_sku or item_number equals its SKU, or whose own stock item''s '
            'item_number does. despatch_unit_cost: quantity-weighted average of the matched lines'' non-null despatch '
            'unit cost over quantities above zero, NULL when none. stock_item_id: the matched stock item, lower-cased, '
            'only when exactly one matched, otherwise NULL.'
            SQL);

        DB::statement('DROP FUNCTION ' . self::LINE_COSTS);
        DB::statement('DROP FUNCTION ' . self::ORDER_LINES);
    }
};
