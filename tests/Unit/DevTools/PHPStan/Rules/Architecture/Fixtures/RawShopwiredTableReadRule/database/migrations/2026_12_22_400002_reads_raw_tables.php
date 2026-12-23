<?php

declare(strict_types=1);

namespace Fixtures\RawShopwiredTableReadRule\Migrations;

final class ReadsRawTables
{
    public const string ORDERS = 'SELECT id FROM shopwired.orders';

    public const string ORDER_LINES = "select sku from\n  shopwired.order_products op";

    public const string PRODUCTS_AND_VARIATIONS = <<<'SQL'
        CREATE VIEW catalog.example AS
        SELECT p.sku
        FROM (shopwired.products p JOIN "shopwired"."product_variations" v ON v.product_id = p.id)
        LEFT JOIN shopwired.products again ON again.id = p.id
        SQL;

    public function interpolated(string $where): string
    {
        return <<<SQL
            SELECT 1 FROM ONLY shopwired.orders WHERE {$where}
            SQL;
    }
}
