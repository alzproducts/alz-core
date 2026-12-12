<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\AdsExclude\AdsExcludeLabelChangeDTO;
use App\Application\Catalog\AdsExclude\AdsExcludeRuleParams;
use App\Application\Catalog\Enums\CreditTier;
use App\Application\Contracts\Catalog\AdsExcludeLabelQueryRepositoryInterface;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Database\DatabaseGateway;
use DateTimeImmutable;
use Override;
use Webmozart\Assert\Assert;

/**
 * Judges each active ShopWired parent product over its product SKU and every variation SKU summed, so a weak variation
 * of a popular product is never excluded on its own. Sales, costs and refunds follow ProductProfitReportQueryRepository:
 * web gross profit is CHECKOUT net sales less cost, absorbed delivery and refunds, with returned units taken out of
 * their line. PMax spend is Google spend on the PMax campaign, matched to a SKU case-insensitively.
 *
 * A product with a web line missing its cost price is never tagged by the rule, since its profit is unreliable. An
 * override names a SKU and holds for that SKU's whole product; never_exclude beats force_exclude.
 */
final class AdsExcludeLabelQueryRepository implements AdsExcludeLabelQueryRepositoryInterface
{
    private const string SQL = <<<'SQL'
        WITH
        b AS MATERIALIZED (
            SELECT
                d.from_day,
                d.recent_day,
                d.to_day,
                d.from_day::timestamp AT TIME ZONE 'Europe/London' AS placed_from,
                d.recent_day::timestamp AT TIME ZONE 'Europe/London' AS recent_from,
                d.to_day::timestamp AT TIME ZONE 'Europe/London' AS placed_before
            FROM (SELECT ?::date AS from_day, ?::date AS recent_day, ?::date AS to_day) d
        ),
        sku_parent AS MATERIALIZED (
            SELECT lower(sku) AS sku_key, external_id AS parent_id
            FROM shopwired.products
            WHERE sku IS NOT NULL
            UNION
            SELECT lower(sku), product_external_id
            FROM shopwired.product_variations
            WHERE sku IS NOT NULL
        ),
        line_cost AS MATERIALIZED (
            SELECT c.shopwired_order_line_id, c.unit_cost
            FROM b CROSS JOIN LATERAL catalog.order_line_costs_between(b.placed_from, b.placed_before) c
        ),
        adjustment AS MATERIALIZED (
            SELECT a.shopwired_order_line_id, a.returned_units, a.refunds
            FROM b CROSS JOIN LATERAL catalog.product_profit_line_adjustments_between(b.placed_from, b.placed_before) a
        ),
        line AS MATERIALIZED (
            SELECT
                sp.parent_id,
                l.payment_type,
                l.placed_at >= b.recent_from AS recent,
                CASE WHEN r.returned = 0 THEN l.net_sales ELSE l.net_sales * k.quantity / l.quantity END AS net_sales,
                c.unit_cost * k.quantity AS cost,
                coalesce(l.absorbed_delivery_estimate, 0) AS absorbed_delivery_estimate,
                coalesce(a.refunds, 0) AS refunds
            FROM b
            JOIN catalog.product_profit_sale_lines l ON l.placed_at >= b.placed_from AND l.placed_at < b.placed_before
            JOIN sku_parent sp ON sp.sku_key = lower(l.sku)
            LEFT JOIN line_cost c ON c.shopwired_order_line_id = l.shopwired_order_line_id
            LEFT JOIN adjustment a ON a.shopwired_order_line_id = l.shopwired_order_line_id
            CROSS JOIN LATERAL (SELECT coalesce(a.returned_units, 0) AS returned) r
            CROSS JOIN LATERAL (SELECT l.quantity - r.returned AS quantity) k
        ),
        web AS (
            SELECT
                parent_id,
                sum(g.gross_profit) AS gross_profit,
                coalesce(sum(g.gross_profit) FILTER (WHERE recent), 0) AS recent_gross_profit,
                count(*) FILTER (WHERE cost IS NULL) AS lines_without_cost
            FROM line
            CROSS JOIN LATERAL (
                SELECT net_sales - coalesce(cost, 0) - absorbed_delivery_estimate - refunds AS gross_profit
            ) g
            WHERE payment_type = 'CHECKOUT'
            GROUP BY parent_id
        ),
        account AS (
            SELECT parent_id, sum(net_sales) AS net_sales
            FROM line
            WHERE payment_type = 'ACCOUNT'
            GROUP BY parent_id
        ),
        spend AS (
            SELECT
                sp.parent_id,
                sum(s.cost) AS spend,
                coalesce(sum(s.cost) FILTER (WHERE s.date >= b.recent_day), 0) AS recent_spend
            FROM b
            JOIN marketing.ad_product_daily_spend s ON s.date >= b.from_day AND s.date < b.to_day
            JOIN sku_parent sp ON sp.sku_key = lower(s.product_item_id)
            WHERE s.platform = 'google' AND s.campaign_id = ?
            GROUP BY sp.parent_id
        ),
        override AS (
            SELECT
                sp.parent_id,
                bool_or(o.mode = 'never_exclude') AS never_exclude,
                bool_or(o.mode = 'force_exclude') AS force_exclude
            FROM catalog.ads_exclusion_overrides o
            JOIN sku_parent sp ON sp.sku_key = lower(o.sku)
            GROUP BY sp.parent_id
        ),
        classified AS (
            SELECT
                pv.external_id,
                NULLIF(pv.custom_fields->>'custom_label_3', '') AS current_label,
                CASE
                    WHEN o.never_exclude THEN NULL
                    WHEN o.force_exclude THEN ?
                    WHEN s.spend >= ?::numeric
                        AND s.spend >= coalesce(w.gross_profit, 0)
                        AND s.recent_spend >= coalesce(w.recent_gross_profit, 0)
                        AND coalesce(a.net_sales, 0) < ?::numeric
                        AND coalesce(w.lines_without_cost, 0) = 0
                        AND coalesce(cr.credit_tier, '') NOT IN (?, ?)
                        THEN ?
                END AS target_label
            FROM catalog.products_view pv
            LEFT JOIN spend s ON s.parent_id = pv.external_id
            LEFT JOIN web w ON w.parent_id = pv.external_id
            LEFT JOIN account a ON a.parent_id = pv.external_id
            LEFT JOIN override o ON o.parent_id = pv.external_id
            LEFT JOIN catalog.credit_product_popularity_ranking_latest cr ON cr.parent_external_id = pv.external_id
            WHERE pv.is_active = true
        )
        SELECT external_id, target_label
        FROM classified
        WHERE current_label IS DISTINCT FROM target_label
        ORDER BY external_id
        SQL;

    public function __construct(
        private readonly DatabaseGateway $dbGateway,
    ) {}

    #[Override]
    public function findChanges(DateTimeImmutable $today): array
    {
        /** @var list<object{external_id: int, target_label: string|null}> $rows */
        $rows = $this->dbGateway->query(
            fn(): array => $this->dbGateway
                ->connection()
                ->select(self::SQL, self::bindings($today)),
        );

        return \array_map(self::change(...), $rows);
    }

    /**
     * @return list<int|string>
     */
    private static function bindings(DateTimeImmutable $today): array
    {
        return [
            $today->modify('-' . AdsExcludeRuleParams::WINDOW_MONTHS . ' months')->format('Y-m-d'),
            $today->modify('-' . AdsExcludeRuleParams::RECENT_MONTHS . ' months')->format('Y-m-d'),
            $today->format('Y-m-d'),
            AdsExcludeRuleParams::PMAX_CAMPAIGN_ID,
            AdsExcludeRuleParams::LABEL,
            AdsExcludeRuleParams::MIN_PMAX_SPEND,
            AdsExcludeRuleParams::MAX_ACCOUNT_NET_SALES,
            CreditTier::Tier1->value,
            CreditTier::Tier2->value,
            AdsExcludeRuleParams::LABEL,
        ];
    }

    /**
     * @param object{external_id: int, target_label: string|null} $row
     */
    private static function change(object $row): AdsExcludeLabelChangeDTO
    {
        Assert::true(
            $row->target_label === null || $row->target_label === AdsExcludeRuleParams::LABEL,
            'SQL returned an unrecognised Ads Exclude label',
        );

        return new AdsExcludeLabelChangeDTO(
            productId: IntId::from($row->external_id),
            exclude: $row->target_label !== null,
        );
    }
}
