<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.products_with_changed_offers_filters AS

            WITH product_sale_state AS (
                SELECT
                    p.external_id AS product_id,
                    COALESCE(p.filters->'14', '[]'::jsonb) AS slot14,
                    (
                        (p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price)
                        OR EXISTS (
                            SELECT 1
                            FROM catalog.product_variations_view pv
                            WHERE pv.product_id = p.id
                              AND pv.is_on_sale
                        )
                    ) AS is_on_sale
                FROM shopwired.products p
            ),

            diff AS (
                SELECT
                    pss.product_id,
                    COALESCE(
                        (
                            SELECT jsonb_agg(value ORDER BY value)
                            FROM jsonb_array_elements_text(pss.slot14) AS value
                        ),
                        '[]'::jsonb
                    ) AS current_sorted,
                    COALESCE(
                        (
                            SELECT jsonb_agg(value ORDER BY value)
                            FROM (
                                SELECT value
                                FROM jsonb_array_elements_text(pss.slot14) AS value
                                WHERE LOWER(value) <> 'on sale'
                                UNION ALL
                                SELECT 'On Sale' WHERE pss.is_on_sale
                            ) AS combined(value)
                        ),
                        '[]'::jsonb
                    ) AS desired_filter_values
                FROM product_sale_state pss
            )
            SELECT product_id, desired_filter_values
            FROM diff
            WHERE current_sorted IS DISTINCT FROM desired_filter_values
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.products_with_changed_offers_filters AS
            WITH product_sale_state AS (
                SELECT
                    p.external_id AS product_id,
                    COALESCE(p.filters->'14', '[]'::jsonb) AS slot14,
                    (
                        (p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price)
                        OR EXISTS (
                            SELECT 1
                            FROM shopwired.product_variations v
                            WHERE v.product_external_id = p.external_id
                              AND v.sale_price IS NOT NULL
                              AND v.sale_price > 0
                              AND v.sale_price < COALESCE(v.price, p.price)
                        )
                    ) AS is_on_sale
                FROM shopwired.products p
            ),
            diff AS (
                SELECT
                    pss.product_id,
                    COALESCE(
                        (
                            SELECT jsonb_agg(value ORDER BY value)
                            FROM jsonb_array_elements_text(pss.slot14) AS value
                        ),
                        '[]'::jsonb
                    ) AS current_sorted,
                    COALESCE(
                        (
                            SELECT jsonb_agg(value ORDER BY value)
                            FROM (
                                SELECT value
                                FROM jsonb_array_elements_text(pss.slot14) AS value
                                WHERE LOWER(value) <> 'on sale'
                                UNION ALL
                                SELECT 'On Sale' WHERE pss.is_on_sale
                            ) AS combined(value)
                        ),
                        '[]'::jsonb
                    ) AS desired_filter_values
                FROM product_sale_state pss
            )
            SELECT product_id, desired_filter_values
            FROM diff
            WHERE current_sorted IS DISTINCT FROM desired_filter_values
            SQL);
    }
};
