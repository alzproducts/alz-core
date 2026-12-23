<?php

declare(strict_types=1);

namespace Tests\Unit\Static\Support;

use App\DevTools\PHPStan\Rules\Architecture\RawShopwiredTableReadRule;

final class SqlFileRawTableReadCheck
{
    public const array DIRECTORIES = ['database/views', 'database/functions'];

    private const string DEFINES_SOURCE = 'Defines a canonical source.';

    private const string FILTER_SYNC = 'Finds products whose stored filters the sync must rewrite.';

    private const string RANKING = 'products_view reads the snapshots taken from this ranking, so the ranking reads the tables under it.';

    private const string RANGE_REFERENCES = 'Deduplicates only the references placed in range; orders_deduplicated would deduplicate every order first.';

    /** @var array<string, string> each file that may read a raw ShopWired table, with the reason */
    public const array REASONS = [
        'database/functions/catalog.ads_exclude_decisions.sql' => 'Maps every SKU to its parent product; products_view would add stock, margin and ranking work.',
        'database/functions/catalog.order_line_costs_between.sql' => 'Keeps a row for every line, those of superseded orders included.',
        'database/functions/catalog.product_profit_report.sql' => 'Looks up titles by SKU; products_view would add stock, margin and ranking work.',
        'database/functions/catalog.shopwired_linnworks_order_line_items_between.sql' => self::RANGE_REFERENCES,
        'database/functions/catalog.shopwired_linnworks_related_orders_between.sql' => self::RANGE_REFERENCES,
        'database/functions/checkout.basket_recovery_matches.sql' => 'Keeps its own one-row-per-reference pick, which prefers a row with an IP address; the join only adds the reference by unique external ID.',
        'database/views/catalog.credit_product_popularity_ranking.sql' => self::RANKING,
        'database/views/catalog.product_enrichment_view.sql' => 'Reads every SKU for the Mixpanel sync; products_view would add stock, margin and ranking work.',
        'database/views/catalog.product_popularity_ranking.sql' => self::RANKING,
        'database/views/catalog.product_variations_view.sql' => self::DEFINES_SOURCE,
        'database/views/catalog.products_view.sql' => self::DEFINES_SOURCE,
        'database/views/catalog.products_with_changed_offers_filters.sql' => self::FILTER_SYNC,
        'database/views/catalog.products_with_changed_rating_filters.sql' => self::FILTER_SYNC,
        'database/views/catalog.products_with_changed_ratings.sql' => 'Finds products whose stored rating the sync must rewrite.',
        'database/views/catalog.products_with_changed_shipping_offers_filters.sql' => self::FILTER_SYNC,
        'database/views/catalog.products_with_changed_shipping_options_filters.sql' => self::FILTER_SYNC,
        'database/views/catalog.products_with_changed_vat_relief_filters.sql' => self::FILTER_SYNC,
        'database/views/catalog.sku_aliases.sql' => self::DEFINES_SOURCE,
        'database/views/catalog.sku_popularity_ranking.sql' => self::RANKING,
        'database/views/shopwired.order_products_resolved.sql' => self::DEFINES_SOURCE,
        'database/views/shopwired.orders_deduplicated.sql' => self::DEFINES_SOURCE,
    ];

    /**
     * @param array<string, string> $contents SQL file contents keyed by repo-relative path
     *
     * @return list<string> offending paths, each with the fix
     */
    public static function violations(array $contents): array
    {
        if ($contents === []) {
            return ['the file listing is empty'];
        }

        $violations = [];

        foreach ($contents as $path => $content) {
            $tables = RawShopwiredTableReadRule::bannedTablesRead($content);
            $isListed = isset(self::REASONS[$path]);

            if ($tables === [] && $isListed) {
                $violations[] = \sprintf('%s reads no raw table: remove its SqlFileRawTableReadCheck::REASONS entry', $path);
            }

            foreach ($isListed ? [] : $tables as $table) {
                $violations[] = \sprintf('%s reads the raw table %s: read %s, or give the reason in SqlFileRawTableReadCheck::REASONS', $path, $table, RawShopwiredTableReadRule::CANONICAL_SOURCES[$table]);
            }
        }

        return $violations;
    }
}
