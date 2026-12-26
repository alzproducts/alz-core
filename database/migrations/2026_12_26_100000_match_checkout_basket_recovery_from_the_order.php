<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * checkout.basket_recovery_matches starts from the order: each order takes the newest basket with details that fits it,
 * so a later basket from the same IP address no longer hides it. Orders that fit one basket share its row. Columns,
 * flags and the Linnworks condition are unchanged. An order whose IP address is not valid matches nothing, where it used
 * to fail the whole list.
 *
 * @see 2026_12_22_500000_update_checkout_basket_recovery_matches_function
 */
return new class extends Migration {
    private const string PREVIOUS_FUNCTION_MIGRATION = '2026_12_22_500000_update_checkout_basket_recovery_matches_function.php';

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
        $defaultWindowDays = self::DEFAULT_WINDOW_DAYS;
        $matchWindow = self::MATCH_WINDOW;
        $vatReliefComment = self::VAT_RELIEF_COMMENT;
        $giftComment = self::GIFT_COMMENT;
        $giftNote = self::GIFT_NOTE;
        $deliveryDateNote = self::DELIVERY_DATE_NOTE;
        $vatReliefNote = self::VAT_RELIEF_NOTE;
        $linkTypes = self::CANDIDATE_LINK_TYPES;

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
                                   WHEN pg_input_is_valid(trim(split_part(o.customer_device_info->>'ipAddress', ',', 1)), 'inet')
                                   THEN trim(split_part(o.customer_device_info->>'ipAddress', ',', 1))::inet
                               END AS ip
                        FROM shopwired.orders o
                        WHERE o.order_placed_at >= now() - MAKE_INTERVAL(days => scope_window_days)
                          AND o.order_placed_at <= now() + {$matchWindow}
                    ) o
                    ORDER BY reference,
                             (ip IS NULL),
                             external_id DESC
                ),

                order_baskets AS MATERIALIZED (
                    SELECT o.reference, fitting.basket_id
                    FROM orders_dedup o
                    CROSS JOIN LATERAL (
                        SELECT bs.id AS basket_id
                        FROM checkout.basket_snapshots bs
                        WHERE bs.ip_address = o.ip
                          AND bs.basket_total = o.total
                          AND bs.created_at BETWEEN o.order_placed_at - {$matchWindow} AND o.order_placed_at
                          AND (bs.delivery_date IS NOT NULL
                            OR bs.gift_note     IS NOT NULL
                            OR (bs.vat_relief->>'eligible')::boolean IS TRUE)
                        ORDER BY bs.created_at DESC, bs.id DESC
                        LIMIT 1
                    ) fitting
                ),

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
                    FROM (
                        SELECT ob.basket_id,
                               string_agg(o.reference::text, ', ' ORDER BY o.order_placed_at) AS order_number,
                               array_agg(o.reference)                AS order_references,
                               count(*)                              AS match_count,
                               bool_or(o.comments ILIKE {$vatReliefComment}) AS any_order_has_vat_relief,
                               bool_or(o.comments ILIKE {$giftComment})      AS any_order_has_gift,
                               bool_or(o.delivery_date IS NOT NULL)  AS any_order_has_delivery_date
                        FROM order_baskets ob
                        JOIN orders_dedup o ON o.reference = ob.reference
                        GROUP BY ob.basket_id
                    ) m
                    JOIN checkout.basket_snapshots s ON s.id = m.basket_id
                ) matched
                CROSS JOIN LATERAL (
                    SELECT bool_and(COALESCE(d.has_vat_relief, false))    AS linnworks_has_vat_relief,
                           bool_and(COALESCE(d.has_gift_note, false))     AS linnworks_has_gift_note,
                           bool_and(COALESCE(d.has_delivery_date, false)) AS linnworks_has_delivery_date
                    FROM unnest(matched.order_references) r (reference)
                    LEFT JOIN linnworks_details d ON d.reference = r.reference
                ) linnworks
                WHERE NOT only_needs_update
                   OR (matched.order_missing_vat_relief AND NOT linnworks.linnworks_has_vat_relief)
                   OR (matched.order_missing_gift_note AND NOT linnworks.linnworks_has_gift_note)
                   OR (matched.order_missing_delivery_date AND NOT linnworks.linnworks_has_delivery_date)
                ORDER BY matched.snapshot_created_at DESC;
            \$fn\$
            SQL);
    }

    public function down(): void
    {
        (require __DIR__ . '/' . self::PREVIOUS_FUNCTION_MIGRATION)->up();
    }
};
