<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW catalog.products_with_changed_shipping_offers_filters AS
            WITH desired AS (
                SELECT
                    p.external_id AS product_id,
                    COALESCE(p.filters->'20', '[]'::jsonb) AS slot20,
                    CASE
                        WHEN p.custom_fields->>'free_delivery' = 'Standard'
                            THEN '["Free Standard Delivery"]'::jsonb
                        WHEN p.custom_fields->>'free_delivery' = 'Express'
                            THEN '["Free Express Delivery"]'::jsonb
                        ELSE '[]'::jsonb
                    END AS desired_filter_values
                FROM shopwired.products p
            ),
            diff AS (
                SELECT
                    product_id,
                    COALESCE(
                        (
                            SELECT jsonb_agg(value ORDER BY value)
                            FROM jsonb_array_elements_text(slot20) AS value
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
        DB::statement('DROP VIEW IF EXISTS catalog.products_with_changed_shipping_offers_filters');
    }
};
