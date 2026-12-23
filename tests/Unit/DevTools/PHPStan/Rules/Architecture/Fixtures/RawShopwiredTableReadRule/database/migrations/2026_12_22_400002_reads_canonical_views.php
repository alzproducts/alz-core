<?php

declare(strict_types=1);

namespace Fixtures\RawShopwiredTableReadRule\Migrations;

final class ReadsCanonicalViews
{
    public const string SQL = <<<'SQL'
        SELECT o.reference
        FROM catalog.orders_view o
        JOIN shopwired.orders_deduplicated d ON d.external_id = o.external_id
        JOIN shopwired.order_products_resolved op ON op.order_external_id = o.external_id
        SQL;

    public const string WRITES = 'DELETE FROM shopwired.products WHERE id IS NULL';

    public const string COLUMN = 'ALTER TABLE shopwired.orders ADD COLUMN note text';

    public function suffixed(string $suffix): string
    {
        return "SELECT 1 FROM shopwired.orders{$suffix}";
    }
}
