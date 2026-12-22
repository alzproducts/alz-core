<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const string FULFILLING_LINK_TYPES = "'direct', 'split', 'merged'";

    private const string MERGED_AWAY_LINK_TYPE = "'merge_source'";

    private const string SUPERSEDED_ORDER_STATUSES = "'cancelled', 'refunded'";

    private const string ORDER_LINES = 'catalog.shopwired_linnworks_order_lines_between(timestamptz, timestamptz)';

    private const int TWELVE_MONTH_ROWS = 50_000;

    private const int DEFAULT_ROWS = 1_000;

    public function up(): void
    {
        // intentional: PL/pgSQL — Postgres 17 plans a SQL function's body without its dates and ignores plan_cache_mode there.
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
