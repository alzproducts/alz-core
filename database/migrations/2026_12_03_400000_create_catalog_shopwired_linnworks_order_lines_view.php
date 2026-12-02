<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Links each line of a surviving ShopWired order to the Linnworks lines that despatched it.
 *
 * @see docs/adr/0025-order-link-lists-related-not-line-holding-orders.md
 */
return new class extends Migration {
    public function up(): void
    {
        // intentional: candidates leave by link_type, never linnworks.orders.is_cancelled — stale after a merge (ADR 0025).
        // intentional: an unmatched line stays unmatched; no line is paired by elimination.
        // intentional: stock item ids are case-folded and grouped — synced GUID casing varies, and a uuid renders lowercase.
        DB::statement(<<<'SQL'
            CREATE VIEW catalog.shopwired_linnworks_order_lines AS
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
            per_stock_item AS (
                SELECT
                    l.id AS shopwired_order_line_id,
                    c.stock_item_id,
                    sum(c.quantity) AS quantity,
                    sum(c.despatch_unit_cost * c.quantity)
                        FILTER (WHERE c.despatch_unit_cost IS NOT NULL AND c.quantity > 0) AS costed_value,
                    sum(c.quantity)
                        FILTER (WHERE c.despatch_unit_cost IS NOT NULL AND c.quantity > 0) AS costed_quantity
                FROM line l
                JOIN catalog.shopwired_linnworks_related_orders r
                    ON r.shopwired_order_external_id = l.order_external_id
                    AND r.link_type IN ('direct', 'split', 'merged')
                JOIN linnworks.order_item_costs c ON c.linnworks_order_id = r.linnworks_order_id
                LEFT JOIN stock_item si ON si.stock_item_id = c.stock_item_id::text
                WHERE l.sku <> ''
                    AND (l.sku IN (c.sku, c.channel_sku, c.item_number) OR l.sku = ANY (si.item_numbers))
                GROUP BY l.id, c.stock_item_id
            ),
            ranked AS (
                SELECT p.*, max(p.quantity) OVER (PARTITION BY p.shopwired_order_line_id) AS top_quantity
                FROM per_stock_item p
            ),
            matched AS (
                SELECT
                    shopwired_order_line_id,
                    sum(costed_value) / NULLIF(sum(costed_quantity), 0) AS despatch_unit_cost,
                    CASE WHEN count(*) FILTER (WHERE quantity = top_quantity) = 1
                        THEN (array_agg(stock_item_id) FILTER (WHERE quantity = top_quantity))[1]
                    END AS stock_item_id
                FROM ranked
                GROUP BY shopwired_order_line_id
            )
            SELECT
                l.id AS shopwired_order_line_id,
                m.despatch_unit_cost,
                m.stock_item_id,
                CASE WHEN m.shopwired_order_line_id IS NOT NULL THEN 'sku' END AS match_type
            FROM line l
            LEFT JOIN matched m ON m.shopwired_order_line_id = l.id
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.shopwired_linnworks_order_lines IS
            'One row per line of a surviving ShopWired order. A line matches the Linnworks lines of its direct, split '
            'and merged related orders whose sku, channel_sku or item_number equals its SKU, or whose own stock item''s '
            'item_number does. despatch_unit_cost: quantity-weighted average of the matched lines'' non-null despatch '
            'unit cost over quantities above zero, NULL when none. stock_item_id: the matched stock item with the '
            'largest summed quantity, NULL on a tie. match_type: sku, or NULL for an unmatched line.'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.shopwired_linnworks_order_lines');
    }
};
