<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /** A line with no product ID, such as a gift voucher, is not a product sale, even when its SKU matches a product's. */
    private const string PRODUCT_LINES_ONLY = 'AND op.external_id IS NOT NULL';

    private const string EVERY_LINE = '';

    private const string EXCLUDED_ORDER_STATUSES = "'cancelled', 'refunded'";

    private const string RANK_WITHOUT_SALES = '1';

    private const string LOWEST_RANK_WITH_SALES = '2';

    public function up(): void
    {
        $this->replaceView(self::PRODUCT_LINES_ONLY);
    }

    public function down(): void
    {
        $this->replaceView(self::EVERY_LINE);
    }

    private function replaceView(string $lineFilter): void
    {
        DB::statement(strtr(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.sku_popularity_ranking AS
            WITH
            params AS (
                SELECT
                    algorithm_version,
                    main_period_interval   AS main_period,
                    recent_period_interval AS recent_period,
                    w_main,
                    w_recent,
                    w_qty,
                    w_turnover,
                    max_rank
                FROM catalog.sku_popularity_ranking_config
                WHERE is_active = true
            ),

            resolved_lines AS (
                SELECT
                    sa.live_sku,
                    op.quantity::numeric AS quantity,
                    op.total::numeric    AS turnover,
                    o.order_placed_at
                FROM shopwired.orders_deduplicated o
                JOIN shopwired.order_products_resolved op
                    ON op.order_id = o.id
                JOIN catalog.sku_aliases sa
                    ON sa.map_sku = op.sku
                WHERE o.lifecycle_status NOT IN ({EXCLUDED_ORDER_STATUSES})
                  AND op.sku IS NOT NULL
                  {LINE_FILTER}
            ),

            period_totals AS (
                SELECT
                    rl.live_sku,

                    SUM(CASE WHEN rl.order_placed_at >= NOW() - params.main_period
                              AND rl.order_placed_at <  NOW() - params.recent_period
                             THEN rl.quantity ELSE 0 END) AS main_qty,

                    SUM(CASE WHEN rl.order_placed_at >= NOW() - params.main_period
                              AND rl.order_placed_at <  NOW() - params.recent_period
                             THEN rl.turnover ELSE 0 END) AS main_turnover,

                    SUM(CASE WHEN rl.order_placed_at >= NOW() - params.recent_period
                             THEN rl.quantity ELSE 0 END) AS recent_qty,

                    SUM(CASE WHEN rl.order_placed_at >= NOW() - params.recent_period
                             THEN rl.turnover ELSE 0 END) AS recent_turnover
                FROM resolved_lines rl
                CROSS JOIN params
                WHERE rl.order_placed_at >= NOW() - params.main_period
                GROUP BY rl.live_sku
            ),

            skus_with_totals AS (
                SELECT
                    cat.live_sku,
                    cat.parent_external_id,
                    cat.variation_external_id,
                    cat.title,
                    cat.is_active,
                    cat.current_sort_order,
                    COALESCE(pt.main_qty, 0)        AS main_qty,
                    COALESCE(pt.main_turnover, 0)   AS main_turnover,
                    COALESCE(pt.recent_qty, 0)      AS recent_qty,
                    COALESCE(pt.recent_turnover, 0) AS recent_turnover,
                    (COALESCE(pt.main_qty, 0) + COALESCE(pt.recent_qty, 0)) > 0 AS has_any_sales
                FROM (
                    SELECT DISTINCT ON (live_sku)
                        live_sku,
                        parent_external_id,
                        variation_external_id,
                        title,
                        is_active,
                        current_sort_order
                    FROM (
                        SELECT
                            v.sku           AS live_sku,
                            p.external_id   AS parent_external_id,
                            v.external_id   AS variation_external_id,
                            COALESCE(v.sku || ' — ' || p.title, p.title) AS title,
                            p.is_active,
                            p.sort_order    AS current_sort_order,
                            0               AS kind
                        FROM shopwired.product_variations v
                        JOIN shopwired.products p ON p.id = v.product_id
                        WHERE v.sku IS NOT NULL

                        UNION ALL

                        SELECT
                            p.sku           AS live_sku,
                            p.external_id   AS parent_external_id,
                            NULL::int       AS variation_external_id,
                            p.title,
                            p.is_active,
                            p.sort_order    AS current_sort_order,
                            1               AS kind
                        FROM shopwired.products p
                        WHERE p.sku IS NOT NULL
                          AND NOT EXISTS (
                              SELECT 1 FROM shopwired.product_variations v
                              WHERE v.product_id = p.id
                          )
                    ) raw_cat
                    ORDER BY live_sku, kind
                ) cat
                LEFT JOIN period_totals pt
                    ON pt.live_sku = cat.live_sku
            ),

            ranked AS (
                SELECT
                    swt.*,
                    CASE WHEN swt.has_any_sales
                         THEN ({LOWEST_RANK_WITH_SALES} + (params.max_rank - {LOWEST_RANK_WITH_SALES}) * PERCENT_RANK() OVER (PARTITION BY swt.has_any_sales ORDER BY swt.main_qty))::numeric
                         ELSE {RANK_WITHOUT_SALES}::numeric
                    END AS main_qty_rank,
                    CASE WHEN swt.has_any_sales
                         THEN ({LOWEST_RANK_WITH_SALES} + (params.max_rank - {LOWEST_RANK_WITH_SALES}) * PERCENT_RANK() OVER (PARTITION BY swt.has_any_sales ORDER BY swt.main_turnover))::numeric
                         ELSE {RANK_WITHOUT_SALES}::numeric
                    END AS main_turnover_rank,
                    CASE WHEN swt.has_any_sales
                         THEN ({LOWEST_RANK_WITH_SALES} + (params.max_rank - {LOWEST_RANK_WITH_SALES}) * PERCENT_RANK() OVER (PARTITION BY swt.has_any_sales ORDER BY swt.recent_qty))::numeric
                         ELSE {RANK_WITHOUT_SALES}::numeric
                    END AS recent_qty_rank,
                    CASE WHEN swt.has_any_sales
                         THEN ({LOWEST_RANK_WITH_SALES} + (params.max_rank - {LOWEST_RANK_WITH_SALES}) * PERCENT_RANK() OVER (PARTITION BY swt.has_any_sales ORDER BY swt.recent_turnover))::numeric
                         ELSE {RANK_WITHOUT_SALES}::numeric
                    END AS recent_turnover_rank
                FROM skus_with_totals swt
                CROSS JOIN params
            ),

            period_scores AS (
                SELECT
                    r.*,
                    (params.w_qty * r.main_qty_rank + params.w_turnover * r.main_turnover_rank)
                        / NULLIF(params.w_qty + params.w_turnover, 0)  AS main_score,
                    (params.w_qty * r.recent_qty_rank + params.w_turnover * r.recent_turnover_rank)
                        / NULLIF(params.w_qty + params.w_turnover, 0)  AS recent_score
                FROM ranked r
                CROSS JOIN params
            ),

            final_scores AS (
                SELECT
                    ps.*,
                    (params.w_main * ps.main_score + params.w_recent * ps.recent_score)
                        / NULLIF(params.w_main + params.w_recent, 0)   AS final_score
                FROM period_scores ps
                CROSS JOIN params
            )

            SELECT
                params.algorithm_version,
                fs.live_sku,
                fs.parent_external_id,
                fs.variation_external_id,
                fs.title,
                fs.is_active,
                ((params.max_rank + 1) - ROUND(fs.final_score)::int) AS calculated_sort_order,
                fs.current_sort_order,
                fs.main_qty,
                ROUND(fs.main_turnover, 2)           AS main_turnover,
                fs.recent_qty,
                ROUND(fs.recent_turnover, 2)         AS recent_turnover,
                ROUND(fs.main_qty_rank, 2)           AS main_qty_rank,
                ROUND(fs.main_turnover_rank, 2)      AS main_turnover_rank,
                ROUND(fs.recent_qty_rank, 2)         AS recent_qty_rank,
                ROUND(fs.recent_turnover_rank, 2)    AS recent_turnover_rank,
                ROUND(fs.main_score, 2)              AS main_score,
                ROUND(fs.recent_score, 2)            AS recent_score,
                ROUND(fs.final_score, 2)             AS final_score,
                ROUND(fs.recent_score - fs.main_score, 2) AS trend
            FROM final_scores fs
            CROSS JOIN params
        SQL, [
            '{LINE_FILTER}' => $lineFilter,
            '{EXCLUDED_ORDER_STATUSES}' => self::EXCLUDED_ORDER_STATUSES,
            '{RANK_WITHOUT_SALES}' => self::RANK_WITHOUT_SALES,
            '{LOWEST_RANK_WITH_SALES}' => self::LOWEST_RANK_WITH_SALES,
        ]));
    }
};
