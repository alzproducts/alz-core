<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /** The Linnworks channel ShopWired orders are imported through; compared in any case, as Linnworks compares it. */
    private const string SHOPWIRED_LINK_SOURCE = "'dataimportexport'";

    private const string SHOPWIRED_LINK_SUB_SOURCE = "'shopwired'";

    private const int BY_ITEM_NUMBER = 1;

    private const int BY_LIVE_SKU_ITEM_NUMBER = 2;

    private const int BY_CHANNEL_LINK = 3;

    private const int BY_LIVE_SKU_CHANNEL_LINK = 4;

    public function up(): void
    {
        $source = self::SHOPWIRED_LINK_SOURCE;
        $subSource = self::SHOPWIRED_LINK_SUB_SOURCE;
        $byItemNumber = self::BY_ITEM_NUMBER;
        $byLiveSkuItemNumber = self::BY_LIVE_SKU_ITEM_NUMBER;
        $byChannelLink = self::BY_CHANNEL_LINK;
        $byLiveSkuChannelLink = self::BY_LIVE_SKU_CHANNEL_LINK;

        DB::statement(<<<SQL
            CREATE VIEW catalog.sku_stock_items AS
            WITH
            numbered_item AS (
                SELECT si.item_number::text AS sku, min(lower(si.stock_item_id)) AS stock_item_id
                FROM linnworks.stock_items si
                WHERE si.item_number <> ''
                GROUP BY si.item_number
                HAVING min(lower(si.stock_item_id)) = max(lower(si.stock_item_id))
            ),
            channel_link AS (
                SELECT
                    l.channel_sku AS sku,
                    l.stock_item_id::text AS stock_item_id,
                    coalesce(si.is_archived OR si.is_logically_deleted, true) AS is_retired
                FROM linnworks.channel_sku_links l
                LEFT JOIN linnworks.stock_items si ON lower(si.stock_item_id) = l.stock_item_id::text
                WHERE lower(l.source) = {$source} AND lower(l.sub_source) = {$subSource}
                    AND l.stock_item_id IS NOT NULL AND l.channel_sku <> ''
            ),
            linked_item AS (
                SELECT k.sku, min(k.stock_item_id) AS stock_item_id
                FROM (SELECT c.*, bool_and(c.is_retired) OVER (PARTITION BY c.sku) AS has_no_current FROM channel_link c) k
                WHERE k.has_no_current OR NOT k.is_retired
                GROUP BY k.sku
                HAVING min(k.stock_item_id) = max(k.stock_item_id)
            ),
            renamed_sku AS MATERIALIZED (
                SELECT a.map_sku::text AS sku, a.live_sku::text AS live_sku
                FROM catalog.sku_aliases a
                WHERE a.map_sku <> a.live_sku
            ),
            candidate AS (
                SELECT n.sku, n.stock_item_id, {$byItemNumber} AS preference FROM numbered_item n
                UNION ALL
                SELECT r.sku, n.stock_item_id, {$byLiveSkuItemNumber} FROM renamed_sku r JOIN numbered_item n ON n.sku = r.live_sku
                UNION ALL
                SELECT l.sku, l.stock_item_id, {$byChannelLink} FROM linked_item l
                UNION ALL
                SELECT r.sku, l.stock_item_id, {$byLiveSkuChannelLink} FROM renamed_sku r JOIN linked_item l ON l.sku = r.live_sku
            )
            SELECT DISTINCT ON (c.sku) c.sku, c.stock_item_id
            FROM candidate c
            WHERE c.sku <> ''
            ORDER BY c.sku, c.preference
            SQL);
        DB::statement('REVOKE ALL ON catalog.sku_stock_items FROM authenticated, anon');

        DB::statement(<<<'SQL'
            COMMENT ON VIEW catalog.sku_stock_items IS
            'The one Linnworks stock item each SKU stands for, now or before a rename; one row per SKU. stock_item_id '
            '(lower-cased): the item whose item_number is the SKU, else the one whose item_number is its live SKU in '
            'catalog.sku_aliases, else the one linked to the SKU, else to its live SKU, as a ShopWired channel SKU in '
            'linnworks.channel_sku_links, leaving out archived and deleted items when a current one is linked too. A step where several items fit is passed over; a SKU no step resolves has no row.'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW catalog.sku_stock_items');
    }
};
