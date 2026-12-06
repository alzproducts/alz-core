<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

final class CreditTierDriftSql
{
    public const string SQL = <<<'SQL'
        WITH classified AS (
            SELECT
                pv.external_id,
                NULLIF(pv.custom_fields->>'custom_label_0', '') AS current_label,
                latest.credit_tier AS target_label
            FROM catalog.products_view pv
            JOIN catalog.credit_product_popularity_ranking_latest latest
                ON latest.parent_external_id = pv.external_id
            WHERE pv.is_active = true
        )
        SELECT external_id, target_label
        FROM classified
        WHERE current_label IS DISTINCT FROM target_label
        SQL;
}
