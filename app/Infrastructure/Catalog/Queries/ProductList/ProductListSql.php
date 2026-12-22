<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Queries\ProductList;

use Illuminate\Database\Query\Builder;

/**
 * Every json_agg, here and in the catalog.product_list_* functions, pins an ORDER BY on a unique key: the hash covers
 * the aggregate's text.
 */
final class ProductListSql
{
    /** @var list<string> */
    public const array PAGE_COLUMNS = [
        'id', 'external_id', 'sku', 'gtin', 'title', 'slug', 'url', 'price', 'cost_price', 'sale_price',
        'effective_price', 'is_on_sale', 'has_any_sale', 'profit_margin', 'is_active', 'vat_exclusive', 'vat_relief',
        'meta_title', 'meta_description', 'category_ids', 'main_category_ids', 'images', 'custom_fields', 'sort_order',
        'popularity_rank', 'popularity_max', 'shopwired_created_at', 'shopwired_updated_at', 'available_stock',
        'physical_stock', 'price_last_updated_at', 'cost_price_last_updated_at',
    ];

    /** @var array<string, string> list_inputs column => SQL expression */
    public const array LIST_INPUT_COLUMNS = [
        'external_id' => 'p.external_id', 'sku' => 'p.sku', 'gtin' => 'p.gtin', 'title' => 'p.title',
        'slug' => 'p.slug', 'url' => 'p.url', 'price' => 'p.price', 'cost_price' => 'p.cost_price',
        'sale_price' => 'p.sale_price', 'rrp' => 'e.rrp', 'effective_price' => 'p.effective_price',
        'is_on_sale' => 'p.is_on_sale', 'has_any_sale' => 'p.has_any_sale', 'profit_margin' => 'p.profit_margin',
        'is_active' => 'p.is_active', 'vat_exclusive' => 'p.vat_exclusive', 'vat_relief' => 'p.vat_relief',
        'meta_title' => 'p.meta_title', 'meta_description' => 'p.meta_description', 'category_ids' => 'p.category_ids',
        'main_category_ids' => 'p.main_category_ids', 'images' => 'p.images', 'custom_fields' => 'p.custom_fields',
        'sort_order' => 'p.sort_order', 'popularity_rank' => 'p.popularity_rank', 'popularity_max' => 'p.popularity_max',
        'shopwired_created_at' => 'p.shopwired_created_at', 'shopwired_updated_at' => 'p.shopwired_updated_at',
        'available_stock' => 'p.available_stock', 'physical_stock' => 'p.physical_stock',
        'price_last_updated_at' => 'p.price_last_updated_at', 'cost_price_last_updated_at' => 'p.cost_price_last_updated_at',
        'stock_item' => 's.stock_item', 'variations' => "coalesce(v.variations, '[]'::json)",
    ];

    /** @var list<string> shopwired.custom_field_definitions columns */
    public const array CUSTOM_FIELD_DEFINITION_FIELDS = [
        'id', 'external_id', 'name', 'type', 'label', 'item_type', 'sort_order', 'allowed_values',
    ];

    private const string FRAGMENT_JOIN = 'LEFT JOIN catalog.product_list_fragments f'
        . ' ON f.product_id = h.product_id AND f.shape = ? AND f.fingerprint = h.fingerprint';

    private const string NO_FRAGMENT_JOIN = 'LEFT JOIN catalog.product_list_fragments f ON false';

    private const string SHARED_INPUTS = <<<'SQL'
        SELECT (SELECT coalesce(json_agg(d ORDER BY d.item_type, d.sort_order, d.name, d.external_id), '[]'::json)
                FROM (SELECT {definition_columns} FROM shopwired.custom_field_definitions c) d) AS custom_field_definitions
        SQL;

    // intentional: the shared inputs stay out of the page rows; each row would carry a copy and spill the page-order sort to disk.
    private const string TEMPLATE = <<<'SQL'
        WITH page AS MATERIALIZED (
        {page}
        ),
        list_inputs AS (
          SELECT {list_input_columns}
          FROM page p
          LEFT JOIN catalog.product_extra_data e ON e.sku = p.sku
          LEFT JOIN catalog.product_list_stock_items(ARRAY(SELECT sku FROM page WHERE sku IS NOT NULL)) s ON s.sku = p.sku
          LEFT JOIN catalog.product_list_variations(ARRAY(SELECT id FROM page)) v ON v.product_id = p.id
        ),
        shared_hash AS MATERIALIZED (
          SELECT md5(row_to_json(s)::text) AS h FROM ({shared_inputs}) s
        ),
        hashed AS MATERIALIZED (
          SELECT x.product_id, x.page_pos, x.page_total, x.inputs, md5(x.inputs::text || ? || sh.h) AS fingerprint
          FROM (SELECT p.id AS product_id, p.page_pos, p.page_total, row_to_json(li) AS inputs
                FROM list_inputs li JOIN page p ON p.external_id = li.external_id) x
          CROSS JOIN shared_hash sh
        )
        SELECT h.product_id, h.fingerprint, h.page_total, f.body AS cached_body,
               CASE WHEN f.body IS NULL THEN h.inputs::text END AS inputs
        FROM hashed h
        {fragment_join}
        ORDER BY h.page_pos
        SQL;

    private const string SHARED_INPUTS_STATEMENT = 'SELECT row_to_json(s)::text AS shared_inputs FROM ({shared_inputs}) s';

    /**
     * @param Builder $page selects {@see self::PAGE_COLUMNS} plus `page_pos` and `page_total`
     *
     * @return array{string, list<mixed>}
     */
    public static function cachedPage(Builder $page, string $salt, string $shape): array
    {
        return [self::statement($page->toSql(), self::FRAGMENT_JOIN), [...$page->getBindings(), $salt, $shape]];
    }

    /**
     * @param Builder $page selects {@see self::PAGE_COLUMNS} plus `page_pos` and `page_total`
     *
     * @return array{string, list<mixed>}
     */
    public static function freshRows(Builder $page, string $salt): array
    {
        return [self::statement($page->toSql(), self::NO_FRAGMENT_JOIN), [...$page->getBindings(), $salt]];
    }

    private static function statement(string $pageSql, string $fragmentJoin): string
    {
        return \strtr(self::TEMPLATE, [
            '{page}' => $pageSql,
            '{list_input_columns}' => self::aliased(self::LIST_INPUT_COLUMNS),
            '{shared_inputs}' => self::sharedInputs(),
            '{fragment_join}' => $fragmentJoin,
        ]);
    }

    public static function sharedInputsStatement(): string
    {
        return \strtr(self::SHARED_INPUTS_STATEMENT, ['{shared_inputs}' => self::sharedInputs()]);
    }

    private static function sharedInputs(): string
    {
        return \strtr(self::SHARED_INPUTS, ['{definition_columns}' => self::prefixed('c', self::CUSTOM_FIELD_DEFINITION_FIELDS)]);
    }

    /**
     * @param array<string, string> $columns
     */
    private static function aliased(array $columns): string
    {
        $parts = [];

        foreach ($columns as $alias => $expression) {
            $parts[] = "{$expression} AS {$alias}";
        }

        return \implode(', ', $parts);
    }

    /**
     * @param list<string> $columns
     */
    private static function prefixed(string $alias, array $columns): string
    {
        return \implode(', ', \array_map(static fn(string $column): string => "{$alias}.{$column}", $columns));
    }
}
