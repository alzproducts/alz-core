<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plans catalog.shopwired_linnworks_order_line_items_between with the range it is called for: the body moves unchanged
 * from a SQL function to a PL/pgSQL one that always uses a custom plan. Rows are unchanged.
 *
 * Postgres 17 plans a SQL function's body without its argument values, so it expected almost no sales in any range and
 * joined lines to related orders with a nested loop that rescans every related order for each line. plan_cache_mode has
 * no effect on a SQL function there. Also restores the twelve-month row estimate that the last replacement of
 * catalog.shopwired_linnworks_order_lines_between dropped.
 *
 * @see 2026_12_21_100001_update_catalog_shopwired_linnworks_order_lines_between_functions
 */
return new class extends Migration {
    /** Related-order link types whose Linnworks orders may hold the sale's despatched lines. */
    private const string FULFILLING_LINK_TYPES = "'direct', 'split', 'merged'";

    /** Related-order link type of the sale's own Linnworks orders that were merged away into a fulfilling one. */
    private const string MERGED_AWAY_LINK_TYPE = "'merge_source'";

    /** ShopWired statuses that lose to any other order sharing the reference: an edited order leaves its original cancelled. */
    private const string SUPERSEDED_ORDER_STATUSES = "'cancelled', 'refunded'";

    private const string ORDER_LINES = 'catalog.shopwired_linnworks_order_lines_between(timestamptz, timestamptz)';

    /** Order-of-magnitude planner estimate of the rows a twelve-month range returns. */
    private const int TWELVE_MONTH_ROWS = 50_000;

    /** Postgres's estimate for a set-returning function declared without ROWS, which down() restores. */
    private const int DEFAULT_ROWS = 1_000;

    public function up(): void
    {
        // intentional: use_column — the returned column names are also PL/pgSQL variables, and the body means the columns.
        $this->replaceLineItems('plpgsql', self::TWELVE_MONTH_ROWS, 'SET plan_cache_mode = force_custom_plan', <<<SQL
            #variable_conflict use_column
            BEGIN
                RETURN QUERY
                {$this->body()};
            END
            SQL);
        DB::statement('ALTER FUNCTION ' . self::ORDER_LINES . ' ROWS ' . self::TWELVE_MONTH_ROWS);
    }

    public function down(): void
    {
        $this->replaceLineItems('sql', self::DEFAULT_ROWS, '', $this->body());
        DB::statement('ALTER FUNCTION ' . self::ORDER_LINES . ' ROWS ' . self::DEFAULT_ROWS);
    }

    /** Replaces the function in place, which keeps its owner, grants and comment. */
    private function replaceLineItems(string $language, int $rows, string $setting, string $body): void
    {
        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION catalog.shopwired_linnworks_order_line_items_between(placed_from timestamptz, placed_before timestamptz)
            RETURNS TABLE (
                shopwired_order_line_id uuid,
                linnworks_order_item_row_id uuid,
                stock_item_id text,
                quantity integer,
                despatch_unit_cost numeric,
                fulfilling_linnworks_order_ids uuid[],
                merged_away_linnworks_order_ids uuid[]
            )
            LANGUAGE {$language}
            STABLE
            SECURITY DEFINER
            ROWS {$rows}
            SET search_path = ''
            {$setting}
            AS \$fn\$
            {$body}
            \$fn\$
            SQL);
    }

    private function body(): string
    {
        $fulfilling = self::FULFILLING_LINK_TYPES;
        $mergedAway = self::MERGED_AWAY_LINK_TYPE;
        $superseded = self::SUPERSEDED_ORDER_STATUSES;

        return <<<SQL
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
            SQL;
    }
};
