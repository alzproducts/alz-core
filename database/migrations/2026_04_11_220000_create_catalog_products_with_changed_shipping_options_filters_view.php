<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.products_with_changed_shipping_options_filters AS
            WITH product_stock_state AS (
                SELECT
                    p.external_id AS product_id,
                    COALESCE(p.filters->'25', '[]'::jsonb) AS slot25,
                    (
                        (p.stock IS NOT NULL AND p.stock > 0)
                        OR EXISTS (
                            SELECT 1 FROM shopwired.product_variations v
                            WHERE v.product_external_id = p.external_id
                              AND v.stock > 0
                        )
                    ) AS is_in_stock
                FROM shopwired.products p
            ),
            desired AS (
                SELECT
                    pss.product_id,
                    pss.slot25,
                    CASE
                        WHEN pss.is_in_stock THEN '["Next Day Delivery Available"]'::jsonb
                        ELSE '[]'::jsonb
                    END AS desired_filter_values
                FROM product_stock_state pss
            ),
            diff AS (
                SELECT
                    product_id,
                    COALESCE(
                        (
                            SELECT jsonb_agg(value ORDER BY value)
                            FROM jsonb_array_elements_text(slot25) AS value
                        ),
                        '[]'::jsonb
                    ) AS current_sorted,
                    desired_filter_values
                FROM desired
            )
            SELECT product_id, desired_filter_values
            FROM diff
            WHERE current_sorted IS DISTINCT FROM desired_filter_values
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.products_with_changed_shipping_options_filters');
    }
};
