<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /** The source of a master that staff uploaded. */
    private const string UPLOADED = 'uploaded';

    /** The only quality tier that needs no work. It comes from the longest side, so a long, thin image can be good and still too small for Google. */
    private const string GOOD = 'good';

    /** Google Merchant Center refuses an image with a shorter side from 31 January 2027. */
    private const int GOOGLE_MIN_SIDE_PX = 500;

    public function up(): void
    {
        $uploaded = self::UPLOADED;
        $good = self::GOOD;
        $minSide = self::GOOGLE_MIN_SIDE_PX;

        DB::statement(<<<SQL
            CREATE VIEW catalog.product_images_view AS
            SELECT
                i.id,
                i.product_external_id,
                i.shopwired_image_id,
                i.shopwired_url,
                i.position,
                coalesce(new_alt_text.alt_text, i.alt_text) AS alt_text,
                i.upload_failure_reason,
                i.removal_failure_reason,
                i.created_at,
                m.quality_tier,
                m.width,
                m.height,
                m.source,
                w.is_waiting,
                w.is_waiting
                    OR i.awaits_sync
                    OR coalesce(p.images @> jsonb_build_array(jsonb_build_object('id', i.shopwired_image_id)), false)
                    OR EXISTS (SELECT 1 FROM catalog.product_image_uploads u WHERE u.product_image_id = i.id) AS is_on_product,
                coalesce(m.source = '{$uploaded}', false) AS has_uploaded_master,
                coalesce(least(m.width, m.height) < {$minSide}, false) AS has_small_side,
                (m.source = '{$uploaded}' AND m.quality_tier = '{$good}' AND least(m.width, m.height) >= {$minSide}) IS NOT TRUE AS needs_work
            FROM catalog.product_images i
            LEFT JOIN catalog.products_view p ON p.external_id = i.product_external_id
            LEFT JOIN LATERAL (
                SELECT version, quality_tier, width, height, source
                FROM catalog.product_image_masters
                WHERE product_image_id = i.id
                ORDER BY version DESC
                LIMIT 1
            ) m ON true
            LEFT JOIN LATERAL (
                SELECT alt_text
                FROM catalog.product_image_masters
                WHERE product_image_id = i.id AND version > coalesce(i.live_master_version, 0) AND alt_text IS NOT NULL
                ORDER BY version DESC
                LIMIT 1
            ) new_alt_text ON true
            CROSS JOIN LATERAL (
                SELECT coalesce(m.source = '{$uploaded}' AND m.version IS DISTINCT FROM i.live_master_version, false) AS is_waiting
            ) w
            WHERE i.removed_at IS NULL
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.product_images_view IS
            'One row per product image that staff have not removed, with its newest master and the alt text that master brings. An image whose is_on_product is false was deleted in ShopWired.'
            SQL);

        // intentional: the catalog default privileges grant authenticated access; only alz-core reads image records.
        DB::statement('REVOKE ALL ON catalog.product_images_view FROM authenticated, anon');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.product_images_view');
    }
};
