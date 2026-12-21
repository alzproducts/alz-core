<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Costs a ShopWired pack line that no costed Linnworks line matches from the pack's components, when the order's
 * Linnworks orders despatched them as separate top-level lines.
 *
 * A pack is costed only when every component of its definition is covered by spare, costed units. Spare units are the
 * component's top-level units on the fulfilling Linnworks orders, less those the ShopWired order sold as separate
 * lines, less those merged in from other sales' Linnworks orders. Pack lines of one order needing the same component
 * claim its spare units in SKU then quantity order, a pack that ends up uncosted included.
 *
 * A pack with a component missing, as when staff swap one for another item, stays uncosted and keeps the supplier cost
 * fallback: the sum of the components that were found would understate it.
 *
 * catalog.shopwired_linnworks_order_line_items_between returns each line's related Linnworks orders, so the costing
 * never walks the relations a second time: the walk is most of the profit report's run time.
 *
 * @see 2026_12_07_200000_create_catalog_product_profit_line_adjustments_between_function
 */
return new class extends Migration {
    /** Related-order link types whose Linnworks orders may hold the sale's despatched lines. */
    private const string FULFILLING_LINK_TYPES = "'direct', 'split', 'merged'";

    /** Related-order link type of the sale's own Linnworks orders that were merged away into a fulfilling one. */
    private const string MERGED_AWAY_LINK_TYPE = "'merge_source'";

    /** Linnworks relation type joining a merged order (parent) to each order merged into it (child). */
    private const string MERGE_RELATION_TYPE = "'ORDER MERGE'";

    /** ShopWired statuses that lose to any other order sharing the reference: an edited order leaves its original cancelled. */
    private const string SUPERSEDED_ORDER_STATUSES = "'cancelled', 'refunded'";

    private const string LINE_ITEMS = 'catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz)';

    public function up(): void
    {
        $fulfilling = self::FULFILLING_LINK_TYPES;
        $mergedAway = self::MERGED_AWAY_LINK_TYPE;
        $mergeRelation = self::MERGE_RELATION_TYPE;

        $this->replaceLineItems(<<<'SQL'
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                linnworks_order_item_row_id uuid,
                stock_item_id text,
                quantity integer,
                despatch_unit_cost numeric,
                fulfilling_linnworks_order_ids uuid[],
                merged_away_linnworks_order_ids uuid[]
            )
            SQL, <<<SQL
            related_order AS MATERIALIZED (
                SELECT r.shopwired_order_external_id AS order_external_id, r.linnworks_order_id, r.link_type
                FROM catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
                WHERE r.link_type IN ({$fulfilling}, {$mergedAway})
            ),
            order_link AS (
                SELECT
                    r.order_external_id,
                    array_agg(r.linnworks_order_id) FILTER (WHERE r.link_type IN ({$fulfilling})) AS fulfilling_ids,
                    array_agg(r.linnworks_order_id) FILTER (WHERE r.link_type IN ({$mergedAway})) AS merged_away_ids
                FROM related_order r
                GROUP BY r.order_external_id
            ),
            matched AS (
                SELECT l.id AS shopwired_order_line_id, c.row_id, lower(c.stock_item_id::text) AS stock_item_id, c.quantity, c.despatch_unit_cost
                FROM line l
                JOIN related_order r ON r.order_external_id = l.order_external_id AND r.link_type IN ({$fulfilling})
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = r.linnworks_order_id
                LEFT JOIN stock_item si ON si.stock_item_id = lower(c.stock_item_id::text)
                WHERE l.sku <> ''
                    AND (l.sku IN (c.sku, c.channel_sku, c.item_number) OR l.sku = ANY (si.item_numbers))
            )
            SELECT l.id, m.row_id, m.stock_item_id, m.quantity, m.despatch_unit_cost, ol.fulfilling_ids, ol.merged_away_ids
            FROM line l
            LEFT JOIN matched m ON m.shopwired_order_line_id = l.id
            LEFT JOIN order_link ol ON ol.order_external_id = l.order_external_id
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz) IS
            'One row per line of a surviving ShopWired order placed in range and each Linnworks line it matches: a '
            'line of its direct, split or merged related orders whose sku, channel_sku or item_number equals its SKU, '
            'or whose own stock item''s item_number does. A line with no match has one row with NULL Linnworks line '
            'columns. fulfilling_linnworks_order_ids: the ShopWired order''s direct, split and merged related orders; '
            'merged_away_linnworks_order_ids: its merge_source ones; each NULL when there is none.'
            SQL);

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
            line_item AS MATERIALIZED (
                SELECT
                    i.shopwired_order_line_id AS line_id,
                    i.stock_item_id,
                    i.quantity,
                    i.despatch_unit_cost,
                    i.fulfilling_linnworks_order_ids AS fulfilling_ids,
                    i.merged_away_linnworks_order_ids AS merged_away_ids
                FROM catalog.shopwired_linnworks_order_line_items_between(placed_from, placed_before) i
            ),
            matched_line AS MATERIALIZED (
                SELECT
                    i.line_id,
                    sum(i.despatch_unit_cost * i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0)
                        / NULLIF(sum(i.quantity) FILTER (WHERE i.despatch_unit_cost IS NOT NULL AND i.quantity > 0), 0) AS unit_cost,
                    CASE WHEN count(DISTINCT i.stock_item_id) = 1 THEN min(i.stock_item_id) END AS stock_item_id
                FROM line_item i
                GROUP BY i.line_id
            ),
            pack_component AS (
                SELECT
                    d.pack_stock_item_id::text AS pack_id,
                    d.component_stock_item_id::text AS component_id,
                    d.quantity AS units_per_pack
                FROM linnworks.composite_definitions d
                WHERE d.quantity > 0
            ),
            pack_sku AS (
                SELECT si.item_number AS sku, min(lower(si.stock_item_id)) AS pack_id
                FROM linnworks.stock_items si
                WHERE si.item_number <> ''
                    AND lower(si.stock_item_id) IN (SELECT pc.pack_id FROM pack_component pc)
                GROUP BY si.item_number
                HAVING count(DISTINCT lower(si.stock_item_id)) = 1
            ),
            pack_need AS MATERIALIZED (
                SELECT
                    m.line_id,
                    op.order_external_id,
                    pc.component_id,
                    pc.units_per_pack,
                    sum(op.quantity * pc.units_per_pack) OVER (
                        PARTITION BY op.order_external_id, pc.component_id ORDER BY op.sku, op.quantity, m.line_id
                        ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                    ) AS units_claimed
                FROM matched_line m
                JOIN shopwired.order_products_resolved op ON op.id = m.line_id
                LEFT JOIN (SELECT DISTINCT c.pack_id FROM pack_component c) matched_pack ON matched_pack.pack_id = m.stock_item_id
                LEFT JOIN pack_sku ps ON ps.sku = op.sku
                JOIN pack_component pc ON pc.pack_id = coalesce(matched_pack.pack_id, ps.pack_id)
                WHERE m.unit_cost IS NULL AND op.quantity > 0
            ),
            pack_order AS (
                SELECT DISTINCT n.order_external_id, i.fulfilling_ids, i.merged_away_ids
                FROM pack_need n
                JOIN line_item i ON i.line_id = n.line_id
            ),
            despatched AS (
                SELECT
                    po.order_external_id,
                    lower(c.stock_item_id::text) AS component_id,
                    sum(c.quantity) AS costed_units,
                    sum(c.despatch_unit_cost * c.quantity) / sum(c.quantity) AS unit_cost
                FROM pack_order po
                CROSS JOIN LATERAL unnest(po.fulfilling_ids) AS fulfilling (linnworks_order_id)
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = fulfilling.linnworks_order_id
                WHERE c.despatch_unit_cost IS NOT NULL AND c.quantity > 0
                GROUP BY po.order_external_id, lower(c.stock_item_id::text)
            ),
            sold_separately AS (
                SELECT op.order_external_id, s.stock_item_id AS component_id, sum(op.quantity) AS units
                FROM (
                    SELECT DISTINCT i.line_id, i.stock_item_id FROM line_item i WHERE i.stock_item_id IS NOT NULL
                ) s
                JOIN shopwired.order_products_resolved op ON op.id = s.line_id
                WHERE op.order_external_id IN (SELECT n.order_external_id FROM pack_need n)
                    AND op.id NOT IN (SELECT n.line_id FROM pack_need n)
                GROUP BY op.order_external_id, s.stock_item_id
            ),
            merged_from_other_sale AS (
                SELECT DISTINCT po.order_external_id, mr.child_linnworks_order_id AS linnworks_order_id
                FROM pack_order po
                CROSS JOIN LATERAL unnest(po.fulfilling_ids || po.merged_away_ids) AS own (linnworks_order_id)
                JOIN linnworks.order_relations mr
                    ON mr.parent_linnworks_order_id = own.linnworks_order_id
                    AND mr.link_type = {$mergeRelation}
                WHERE mr.child_linnworks_order_id <> ALL (po.fulfilling_ids || po.merged_away_ids)
            ),
            other_sale AS (
                SELECT f.order_external_id, lower(c.stock_item_id::text) AS component_id, sum(c.quantity) AS units
                FROM merged_from_other_sale f
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = f.linnworks_order_id
                WHERE c.quantity > 0
                GROUP BY f.order_external_id, lower(c.stock_item_id::text)
            ),
            pack_cost AS (
                SELECT n.line_id, sum(d.unit_cost * n.units_per_pack) AS unit_cost
                FROM pack_need n
                LEFT JOIN despatched d ON d.order_external_id = n.order_external_id AND d.component_id = n.component_id
                LEFT JOIN sold_separately s ON s.order_external_id = n.order_external_id AND s.component_id = n.component_id
                LEFT JOIN other_sale os ON os.order_external_id = n.order_external_id AND os.component_id = n.component_id
                GROUP BY n.line_id
                HAVING bool_and(
                    coalesce(d.costed_units, 0) - coalesce(s.units, 0) - coalesce(os.units, 0) >= n.units_claimed
                )
            )
            SELECT m.line_id, coalesce(m.unit_cost, p.unit_cost), m.stock_item_id
            FROM matched_line m
            LEFT JOIN pack_cost p ON p.line_id = m.line_id
            \$fn\$
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.shopwired_linnworks_order_lines IS
            'One row per line of a surviving ShopWired order. A line matches the Linnworks lines of its direct, split '
            'and merged related orders whose sku, channel_sku or item_number equals its SKU, or whose own stock item''s '
            'item_number does. despatch_unit_cost: quantity-weighted average of the matched lines'' non-null despatch '
            'unit cost over quantities above zero; when none and the line is a pack in linnworks.composite_definitions, '
            'the sum of each component''s despatch unit cost times its units per pack as now defined, only when '
            'those Linnworks orders hold enough costed top-level units of every component beyond the ones sold as '
            'separate lines or merged in from other sales; otherwise NULL. stock_item_id: the matched stock item, '
            'lower-cased, only when exactly one matched, otherwise NULL. Wraps '
            'catalog.shopwired_linnworks_order_lines_between.'
            SQL);
    }

    public function down(): void
    {
        $fulfilling = self::FULFILLING_LINK_TYPES;

        $this->replaceLineItems(<<<'SQL'
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                linnworks_order_item_row_id uuid,
                stock_item_id text,
                quantity integer,
                despatch_unit_cost numeric
            )
            SQL, <<<SQL
            matched AS (
                SELECT l.id AS shopwired_order_line_id, c.row_id, lower(c.stock_item_id::text) AS stock_item_id, c.quantity, c.despatch_unit_cost
                FROM line l
                JOIN catalog.shopwired_linnworks_related_orders_between(placed_from, placed_before) r
                    ON r.shopwired_order_external_id = l.order_external_id
                    AND r.link_type IN ({$fulfilling})
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = r.linnworks_order_id
                LEFT JOIN stock_item si ON si.stock_item_id = lower(c.stock_item_id::text)
                WHERE l.sku <> ''
                    AND (l.sku IN (c.sku, c.channel_sku, c.item_number) OR l.sku = ANY (si.item_numbers))
            )
            SELECT l.id, m.row_id, m.stock_item_id, m.quantity, m.despatch_unit_cost
            FROM line l
            LEFT JOIN matched m ON m.shopwired_order_line_id = l.id
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON FUNCTION catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz) IS
            'One row per line of a surviving ShopWired order placed in range and each Linnworks line it matches: a '
            'line of its direct, split or merged related orders whose sku, channel_sku or item_number equals its SKU, '
            'or whose own stock item''s item_number does. A line with no match has one row with NULL Linnworks columns.'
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

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.shopwired_linnworks_order_lines IS
            'One row per line of a surviving ShopWired order. A line matches the Linnworks lines of its direct, split '
            'and merged related orders whose sku, channel_sku or item_number equals its SKU, or whose own stock item''s '
            'item_number does. despatch_unit_cost: quantity-weighted average of the matched lines'' non-null despatch '
            'unit cost over quantities above zero, NULL when none. stock_item_id: the matched stock item, lower-cased, '
            'only when exactly one matched, otherwise NULL. Wraps catalog.shopwired_linnworks_order_lines_between.'
            SQL);
    }

    /** Drops and recreates the function, because its returned columns change, with its owner and grants. */
    private function replaceLineItems(string $returns, string $matching): void
    {
        $superseded = self::SUPERSEDED_ORDER_STATUSES;

        DB::statement('DROP FUNCTION ' . self::LINE_ITEMS);
        DB::statement(<<<SQL
            CREATE FUNCTION catalog.shopwired_linnworks_order_line_items_between(placed_from timestamptz, placed_before timestamptz)
            {$returns}
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = ''
            AS \$fn\$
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
                             CASE WHEN o.lifecycle_status IN ({$superseded}) THEN 1 ELSE 0 END,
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
            {$matching}
            \$fn\$
            SQL);
        DB::statement('ALTER FUNCTION ' . self::LINE_ITEMS . ' OWNER TO postgres');
        DB::statement('REVOKE ALL ON FUNCTION ' . self::LINE_ITEMS . ' FROM PUBLIC, anon');
        DB::statement('GRANT EXECUTE ON FUNCTION ' . self::LINE_ITEMS . ' TO authenticated, service_role');
    }
};
