<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use RuntimeException;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE shopwired.order_products ALTER COLUMN vat_rate DROP NOT NULL');

        // vat_rate keeps its numeric(5,1) type (CREATE OR REPLACE VIEW refuses a type change) and
        // vat_rate_derived is the last column, so the dependent views keep working.
        DB::statement("
            CREATE OR REPLACE VIEW shopwired.order_products_resolved AS
            SELECT
                op.id,
                op.order_id,
                op.order_external_id,
                op.external_id,
                op.title,
                COALESCE(ed.sku_override, op.sku) AS sku,
                op.price,
                op.price_vat,
                op.total,
                op.total_vat,
                op.original_price,
                op.cost_price,
                op.quantity,
                COALESCE(
                    op.vat_rate,
                    CASE WHEN op.price > 0 AND op.price_vat / op.price * 100 < 1000 THEN ROUND(op.price_vat / op.price * 100) END
                )::numeric(5,1) AS vat_rate,
                op.comments,
                op.variation,
                op.custom_fields,
                op.is_preorder,
                op.preorder_date,
                op.variation_hash,
                op.created_at,
                op.updated_at,
                (op.vat_rate IS NULL AND op.price > 0 AND op.price_vat / op.price * 100 < 1000) AS vat_rate_derived
            FROM shopwired.order_products op
            LEFT JOIN shopwired.order_product_extra_data ed
                ON ed.order_external_id = op.order_external_id
                AND ed.external_id = op.external_id
                AND COALESCE(ed.variation_hash, '') = COALESCE(op.variation_hash, '')
        ");
    }

    /**
     * intentional: irreversible. Stored NULL vat_rate rows block restoring NOT NULL, and Postgres cannot
     * drop the view's vat_rate_derived column without dropping its dependent views.
     */
    public function down(): void
    {
        throw new RuntimeException('Irreversible: stored NULL vat_rate rows and the view\'s vat_rate_derived column cannot be rolled back.');
    }
};
