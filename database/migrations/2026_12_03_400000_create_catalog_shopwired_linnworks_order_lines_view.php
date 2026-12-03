<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Links each line of a surviving ShopWired order to the Linnworks lines that despatched it.
 *
 * Step 1 - find the order's related Linnworks orders. Take the orders catalog.shopwired_linnworks_related_orders
 * lists for the ShopWired order as direct, split or merged. Merged-away orders (merge_source) are left out by that
 * link type, never by linnworks.orders.is_cancelled, which is stale for orders merged after they were synced. Resend
 * and exchange orders are left out until a cost-accuracy issue costs them. A listed order is only related: it may
 * hold none of this line's goods, so the next step decides which of its lines count.
 *
 * Step 2 - match the line to those orders' Linnworks lines by SKU or stock item. A Linnworks line matches when its
 * sku, channel_sku or item_number equals the ShopWired line's SKU, or when its own stock item's item_number does
 * (some lines have a blank sku but still carry a stock item). Each Linnworks line counts once however many of these
 * it satisfies. A line with no match stays in the view with null cost and null stock item; it is never paired by
 * elimination.
 *
 * Step 3 - cost the line from the matched lines. despatch_unit_cost is the average of their non-null despatch unit
 * costs weighted by quantity, over quantities above zero, so a SKU split across orders costs the same whichever
 * order holds it; it is null when none is costed, never zero. stock_item_id is the matched stock item, lower-cased
 * because Linnworks stores ids with inconsistent capitals, and only when exactly one stock item matched: with two
 * or more it is null, so the consumer never guesses between them.
 *
 * @see docs/adr/0025-order-link-lists-related-not-line-holding-orders.md
 */
return new class extends Migration {
    public function up(): void
    {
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
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.shopwired_linnworks_order_lines');
    }
};
