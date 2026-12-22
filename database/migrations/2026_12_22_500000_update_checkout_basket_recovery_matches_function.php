<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The default (needs update) filter of checkout.basket_recovery_matches leaves out an order once its Linnworks orders'
 * notes hold every detail it lost; when several orders fit one basket, each of them needs its own notes. Columns and the order_missing_* flags are unchanged: they describe the ShopWired order.
 *
 * @see 2026_06_19_100000_create_checkout_basket_recovery_matches_function
 */
return new class extends Migration {
    private const int DEFAULT_WINDOW_DAYS = 4;

    /** Longest time between a basket being logged and its order being placed. */
    private const string MATCH_WINDOW = "INTERVAL '30 minutes'";

    private const string VAT_RELIEF_COMMENT = "'%vat relief%'";

    private const string GIFT_COMMENT = "'%gift%'";

    /** Note texts the Connect order sync writes. */
    private const string GIFT_NOTE = "'%PROCESSING WARNING ORDER CONTAINS GIFT NOTE%'";

    private const string DELIVERY_DATE_NOTE = "'%Dispatch __/__/____ for delivery __/__/____ (SW)%'";

    private const string VAT_RELIEF_NOTE = "'%VAT relief form completed at checkout by %, recovered by alz-core%'";

    /** Related Linnworks orders that may hold the sale's despatched lines; merged-away orders and resends do not count. */
    private const string CANDIDATE_LINK_TYPES = "'direct', 'split', 'merged'";

    public function up(): void
    {
        $matchWindow = self::MATCH_WINDOW;
        $linkTypes = self::CANDIDATE_LINK_TYPES;
        $giftNote = self::GIFT_NOTE;
        $deliveryDateNote = self::DELIVERY_DATE_NOTE;
        $vatReliefNote = self::VAT_RELIEF_NOTE;

        $this->replaceFunction(
            linnworksCte: <<<SQL
                ,
                linnworks_details AS MATERIALIZED (
                    SELECT o.reference,
                           bool_or(n.note->>'note' ILIKE {$vatReliefNote})    AS has_vat_relief,
                           bool_or(n.note->>'note' ILIKE {$giftNote})         AS has_gift_note,
                           bool_or(n.note->>'note' ILIKE {$deliveryDateNote}) AS has_delivery_date
                    FROM catalog.shopwired_linnworks_related_orders_between(
                             now() - MAKE_INTERVAL(days => scope_window_days),
                             now() + {$matchWindow}
                         ) r
                    JOIN shopwired.orders o ON o.external_id = r.shopwired_order_external_id
                    JOIN linnworks.orders lo ON lo.linnworks_order_id = r.linnworks_order_id
                    CROSS JOIN LATERAL jsonb_array_elements(lo.notes) n (note)
                    WHERE r.link_type IN ({$linkTypes})
                      AND NOT lo.is_cancelled
                    GROUP BY o.reference
                )
                SQL,
            linnworksJoin: <<<'SQL'
                CROSS JOIN LATERAL (
                    SELECT bool_and(COALESCE(d.has_vat_relief, false))    AS linnworks_has_vat_relief,
                           bool_and(COALESCE(d.has_gift_note, false))     AS linnworks_has_gift_note,
                           bool_and(COALESCE(d.has_delivery_date, false)) AS linnworks_has_delivery_date
                    FROM unnest(matched.order_references) r (reference)
                    LEFT JOIN linnworks_details d ON d.reference = r.reference
                ) linnworks
                SQL,
            needsUpdate: <<<'SQL'
                   (matched.order_missing_vat_relief AND NOT linnworks.linnworks_has_vat_relief)
                OR (matched.order_missing_gift_note AND NOT linnworks.linnworks_has_gift_note)
                OR (matched.order_missing_delivery_date AND NOT linnworks.linnworks_has_delivery_date)
                SQL,
        );
    }

    public function down(): void
    {
        $this->replaceFunction(
            linnworksCte: '',
            linnworksJoin: '',
            needsUpdate: <<<'SQL'
                   matched.order_missing_vat_relief
                OR matched.order_missing_gift_note
                OR matched.order_missing_delivery_date
                SQL,
        );
    }

    private function replaceFunction(string $linnworksCte, string $linnworksJoin, string $needsUpdate): void
    {
        $defaultWindowDays = self::DEFAULT_WINDOW_DAYS;
        $matchWindow = self::MATCH_WINDOW;
        $vatReliefComment = self::VAT_RELIEF_COMMENT;
        $giftComment = self::GIFT_COMMENT;

        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION checkout.basket_recovery_matches(
                scope_window_days int DEFAULT {$defaultWindowDays},
                only_needs_update bool DEFAULT true
            )
            RETURNS TABLE (
                basket_total numeric,
                delivery_date text,
                gift_note text,
                vat_relief jsonb,
                snapshot_created_at timestamptz,
                order_number text,
                match_count bigint,
                multiple_orders_placed_within_timeframe boolean,
                order_missing_vat_relief boolean,
                order_missing_gift_note boolean,
                order_missing_delivery_date boolean,
                has_missing_data boolean
            )
            LANGUAGE sql STABLE
            AS \$fn\$
                WITH
                latest_snapshot AS (
                    SELECT DISTINCT ON (bs.ip_address)
                           bs.ip_address,
                           bs.basket_total,
                           bs.delivery_date,
                           bs.gift_note,
                           bs.vat_relief,
                           bs.created_at
                    FROM checkout.basket_snapshots bs
                    WHERE (bs.delivery_date IS NOT NULL
                        OR bs.gift_note     IS NOT NULL
                        OR (bs.vat_relief->>'eligible')::boolean IS TRUE)
                      AND bs.created_at >= now() - MAKE_INTERVAL(days => scope_window_days)
                    ORDER BY bs.ip_address, bs.created_at DESC
                ),

                orders_dedup AS MATERIALIZED (
                    SELECT DISTINCT ON (reference)
                           reference,
                           total,
                           order_placed_at,
                           comments,
                           delivery_date,
                           ip
                    FROM (
                        SELECT o.reference,
                               o.total,
                               o.order_placed_at,
                               o.comments,
                               o.delivery_date,
                               o.external_id,
                               CASE
                                   WHEN trim(split_part(o.customer_device_info->>'ipAddress', ',', 1))
                                            ~ '^(\d{1,3}\.){3}\d{1,3}$|^[0-9a-fA-F:]+$'
                                   THEN trim(split_part(o.customer_device_info->>'ipAddress', ',', 1))::inet
                               END AS ip
                        FROM shopwired.orders o
                        WHERE o.order_placed_at >= now() - MAKE_INTERVAL(days => scope_window_days)
                          AND o.order_placed_at <= now() + {$matchWindow}
                    ) o
                    ORDER BY reference,
                             (ip IS NULL),
                             external_id DESC
                ){$linnworksCte}

                SELECT matched.basket_total,
                       matched.delivery_date,
                       matched.gift_note,
                       matched.vat_relief,
                       matched.snapshot_created_at,
                       matched.order_number,
                       matched.match_count,
                       matched.multiple_orders_placed_within_timeframe,
                       matched.order_missing_vat_relief,
                       matched.order_missing_gift_note,
                       matched.order_missing_delivery_date,
                       (   matched.order_missing_vat_relief
                        OR matched.order_missing_gift_note
                        OR matched.order_missing_delivery_date) AS has_missing_data
                FROM (
                    SELECT s.basket_total,
                           s.delivery_date,
                           s.gift_note,
                           s.vat_relief,
                           s.created_at        AS snapshot_created_at,
                           m.order_number,
                           m.order_references,
                           m.match_count,
                           (m.match_count > 1) AS multiple_orders_placed_within_timeframe,

                           ((s.vat_relief->>'eligible')::boolean IS TRUE
                                AND NOT COALESCE(m.any_order_has_vat_relief, false))    AS order_missing_vat_relief,
                           (NULLIF(s.gift_note, '') IS NOT NULL
                                AND NOT COALESCE(m.any_order_has_gift, false))          AS order_missing_gift_note,
                           (s.delivery_date IS NOT NULL
                                AND NOT COALESCE(m.any_order_has_delivery_date, false)) AS order_missing_delivery_date
                    FROM latest_snapshot s
                    JOIN LATERAL (
                        SELECT string_agg(o.reference::text, ', ' ORDER BY o.order_placed_at) AS order_number,
                               array_agg(o.reference)                AS order_references,
                               count(*)                              AS match_count,
                               bool_or(o.comments ILIKE {$vatReliefComment}) AS any_order_has_vat_relief,
                               bool_or(o.comments ILIKE {$giftComment})      AS any_order_has_gift,
                               bool_or(o.delivery_date IS NOT NULL)  AS any_order_has_delivery_date
                        FROM orders_dedup o
                        WHERE o.ip              =  s.ip_address
                          AND o.total           =  s.basket_total
                          AND o.order_placed_at >= s.created_at
                          AND o.order_placed_at <= s.created_at + {$matchWindow}
                    ) m ON m.match_count > 0
                ) matched
                {$linnworksJoin}
                WHERE NOT only_needs_update
                   OR {$needsUpdate}
                ORDER BY matched.snapshot_created_at DESC;
            \$fn\$
            SQL);
    }
};
