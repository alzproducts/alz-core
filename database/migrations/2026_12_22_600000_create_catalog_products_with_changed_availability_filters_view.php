<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const string FILTER_SLOT = '11';

    private const string AVAILABLE_FILTER_VALUE = 'Available';

    /** Product custom field; any text in it marks the product discontinued. */
    private const string DISCONTINUED_FIELD = 'discontinued';

    /** Product custom field; a Unix timestamp. The preorder is active while its date is later than today. */
    private const string PREORDER_DATE_FIELD = 'preorder_date';

    private const string TIME_ZONE = 'Europe/London';

    public function up(): void
    {
        DB::statement(strtr(<<<'SQL'
            CREATE VIEW catalog.products_with_changed_availability_filters AS
            WITH product_state AS (
                SELECT
                    p.external_id AS product_id,
                    COALESCE(p.filters->{FILTER_SLOT}, '[]'::jsonb) AS current_filter_values,
                    (
                        COALESCE(p.stock, 0) > 0
                        OR EXISTS (
                            SELECT 1 FROM catalog.product_variations_view v
                            WHERE v.product_external_id = p.external_id
                              AND v.stock > 0
                        )
                    ) AS is_in_stock,
                    COALESCE(p.custom_fields->>{DISCONTINUED_FIELD}, '') <> '' AS is_discontinued,
                    CASE
                        WHEN jsonb_typeof(p.custom_fields->{PREORDER_DATE_FIELD}) = 'number' THEN
                            (to_timestamp((p.custom_fields->>{PREORDER_DATE_FIELD})::double precision) AT TIME ZONE {TIME_ZONE})::date
                                > (now() AT TIME ZONE {TIME_ZONE})::date
                        ELSE false
                    END AS has_active_preorder
                FROM shopwired.products p
            ),
            desired AS (
                SELECT
                    product_id,
                    current_filter_values,
                    CASE
                        WHEN is_in_stock OR NOT (has_active_preorder OR is_discontinued)
                            THEN jsonb_build_array({AVAILABLE_FILTER_VALUE}::text)
                        ELSE '[]'::jsonb
                    END AS desired_filter_values
                FROM product_state
            )
            SELECT product_id, desired_filter_values
            FROM desired
            WHERE current_filter_values IS DISTINCT FROM desired_filter_values
            SQL, [
            '{FILTER_SLOT}' => "'" . self::FILTER_SLOT . "'",
            '{AVAILABLE_FILTER_VALUE}' => "'" . self::AVAILABLE_FILTER_VALUE . "'",
            '{DISCONTINUED_FIELD}' => "'" . self::DISCONTINUED_FIELD . "'",
            '{PREORDER_DATE_FIELD}' => "'" . self::PREORDER_DATE_FIELD . "'",
            '{TIME_ZONE}' => "'" . self::TIME_ZONE . "'",
        ]));
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.products_with_changed_availability_filters');
    }
};
