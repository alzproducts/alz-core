<?php

declare(strict_types=1);

namespace Fixtures\RawShopwiredTableReadRule\App;

final class Repository
{
    public const string SQL = <<<'SQL'
        SELECT l.sku
        FROM catalog.product_popularity_ranking_latest l
        INNER JOIN shopwired.products p ON p.external_id = l.parent_external_id
        SQL;
}
