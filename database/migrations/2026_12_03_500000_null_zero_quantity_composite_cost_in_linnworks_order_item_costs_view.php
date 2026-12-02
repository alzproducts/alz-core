<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A composite whose costed child lines all have zero quantity sums to zero; it costs null, never zero.
 *
 * @see CONTEXT.md Despatch cost
 */
return new class extends Migration {
    public function up(): void
    {
        $this->replaceView(requirePositiveTotal: true);
    }

    public function down(): void
    {
        $this->replaceView(requirePositiveTotal: false);
    }

    private function replaceView(bool $requirePositiveTotal): void
    {
        $positiveTotal = $requirePositiveTotal ? ' AND c.total_cost > 0' : '';

        // intentional: never reads unit_cost (zero on almost every line) or a composite parent's own despatch_stock_unit_cost.
        DB::statement(<<<SQL
            CREATE OR REPLACE VIEW linnworks.order_item_costs AS
            SELECT
                i.linnworks_order_id,
                i.row_id,
                i.stock_item_id,
                i.sku,
                i.channel_sku,
                i.item_number,
                i.quantity,
                CASE
                    WHEN c.child_count IS NULL THEN NULLIF(GREATEST(i.despatch_stock_unit_cost, 0), 0)
                    WHEN c.all_costed AND i.quantity > 0{$positiveTotal} THEN c.total_cost / i.quantity
                END AS despatch_unit_cost
            FROM linnworks.order_items i
            LEFT JOIN LATERAL (
                SELECT
                    count(*) AS child_count,
                    bool_and(ch.despatch_stock_unit_cost > 0) AS all_costed,
                    sum(ch.despatch_stock_unit_cost * ch.quantity) AS total_cost
                FROM linnworks.order_items ch
                WHERE ch.linnworks_order_id = i.linnworks_order_id
                    AND ch.parent_item_id = i.row_id
            ) c ON c.child_count > 0
            WHERE i.parent_item_id IS NULL
                AND NOT i.is_service
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW linnworks.order_item_costs IS
            'One row per top-level, non-service Linnworks order line. despatch_unit_cost: a line without child lines takes '
            'its positive despatch_stock_unit_cost; a composite takes the sum of its child lines'' cost times quantity '
            'divided by its own quantity, only when every child line is costed and the sum is positive. NULL otherwise, never zero: '
            'the consumer falls back to the default supplier cost.'
            SQL);
    }
};
