<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string TABLE = 'utils.sql_object_versions';

    // intentional: matches no file, so the step after the migrate re-creates every object from its file.
    private const string NO_HASH = '';

    /** The views that moved to database/views, as earlier migrations left them. */
    private const array VIEWS = [
        'catalog.business_domains_view',
        'catalog.credit_product_popularity_ranking',
        'catalog.credit_product_popularity_ranking_latest',
        'catalog.customers_view',
        'catalog.order_line_costs',
        'catalog.orders_view',
        'catalog.product_enrichment_view',
        'catalog.product_popularity_ranking',
        'catalog.product_popularity_ranking_latest',
        'catalog.product_profit_lines',
        'catalog.product_profit_sale_lines',
        'catalog.product_variations_view',
        'catalog.products_view',
        'catalog.products_with_changed_availability_filters',
        'catalog.products_with_changed_offers_filters',
        'catalog.products_with_changed_rating_filters',
        'catalog.products_with_changed_ratings',
        'catalog.products_with_changed_shipping_offers_filters',
        'catalog.products_with_changed_shipping_options_filters',
        'catalog.products_with_changed_vat_relief_filters',
        'catalog.shopwired_linnworks_order_lines',
        'catalog.shopwired_linnworks_related_orders',
        'catalog.sku_aliases',
        'catalog.sku_popularity_ranking',
        'catalog.sku_popularity_ranking_latest',
        'catalog.sku_stock_items',
        'linnworks.order_item_costs',
        'marketing.potential_conversions_view',
        'quickbooks.order_sync_source',
        'shopwired.order_products_resolved',
        'shopwired.orders_deduplicated',
    ];

    /** The functions that moved to database/functions, as earlier migrations left them. */
    private const array FUNCTIONS = [
        'catalog.ads_exclude_decisions',
        'catalog.buyer_class_for_email',
        'catalog.order_line_costs_between',
        'catalog.product_ad_spend_between',
        'catalog.product_list_stock_items',
        'catalog.product_list_variations',
        'catalog.product_profit_entries_between',
        'catalog.product_profit_exceptions_between',
        'catalog.product_profit_line_adjustments_between',
        'catalog.product_profit_lines_between',
        'catalog.product_profit_report',
        'catalog.product_profit_report_by_product',
        'catalog.shopwired_linnworks_despatch_costs_between',
        'catalog.shopwired_linnworks_order_line_items_between',
        'catalog.shopwired_linnworks_order_lines_between',
        'catalog.shopwired_linnworks_related_orders_between',
        'checkout.basket_recovery_matches',
    ];

    public function up(): void
    {
        Schema::create(self::TABLE, static function (Blueprint $table): void {
            $table->text('name')->primary();
            $table->rawColumn('oid', 'oid');
            $table->text('hash');
        });

        if ($this->isFreshBuild()) {
            $this->dropObjects();

            return;
        }

        $this->recordObjects();
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }

    private function isFreshBuild(): bool
    {
        return DB::table('migrations')->distinct()->count('batch') <= 1;
    }

    /** Later migrations then fail on a fresh build if they read a covered object, which exists only after the migrate. */
    private function dropObjects(): void
    {
        DB::statement('DROP VIEW ' . implode(', ', self::VIEWS));
        DB::statement('DROP FUNCTION ' . implode(', ', self::FUNCTIONS));
    }

    private function recordObjects(): void
    {
        DB::insert(
            'INSERT INTO ' . self::TABLE . <<<'SQL'
                 (name, oid, hash)
                SELECT v.name, to_regclass(v.name)::oid, ?
                FROM unnest(string_to_array(?, ',')) v (name)
                WHERE to_regclass(v.name) IS NOT NULL
                UNION ALL
                SELECT f.name, to_regproc(f.name)::oid, ?
                FROM unnest(string_to_array(?, ',')) f (name)
                WHERE to_regproc(f.name) IS NOT NULL
                SQL,
            [self::NO_HASH, implode(',', self::VIEWS), self::NO_HASH, implode(',', self::FUNCTIONS)],
        );
    }
};
