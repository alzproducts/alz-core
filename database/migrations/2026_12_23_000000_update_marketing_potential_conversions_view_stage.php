<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /** Matches call-tracking.attribution_window_hours, counted from when the visit was last shown its number. */
    private const string ATTRIBUTION_WINDOW = '6 hours';

    /** Of several actions, the first status here that any action has is the one shown. */
    private const array STATUS_PRECEDENCE = ['completed', 'failed', 'processing', 'pending'];

    private const string LEAD_ACTION_TYPE = 'lead_received';

    private const string QUOTE_ACTION_TYPE = 'quote_issued';

    private const string HELPSCOUT_ACTION_TYPE = 'helpscout';

    private const string FORM_SOURCE = 'form';

    /** A call has no quote step, so a sent call lead is finished. */
    private const string CALL_SOURCE = 'call';

    private const string FAILED_STATUS = 'failed';

    private const string COMPLETED_STATUS = 'completed';

    private const array SENDING_STATUSES = ['pending', 'processing'];

    /** The four tab stages are the ContactSubmissionView values. */
    private const string TRIAGE_STAGE = 'triage';

    private const string AWAITING_QUOTE_STAGE = 'awaiting-quote';

    private const string FAILED_STAGE = 'failed';

    private const string COMPLETED_STAGE = 'completed';

    /** Shown in no tab; only a lead that was never sent gets it. */
    private const string DISMISSED_STAGE = 'dismissed';

    public function up(): void
    {
        $attributionWindow = self::ATTRIBUTION_WINDOW;
        $leadActionType = self::LEAD_ACTION_TYPE;
        $quoteActionType = self::QUOTE_ACTION_TYPE;
        $helpscoutActionType = self::HELPSCOUT_ACTION_TYPE;
        $formSource = self::FORM_SOURCE;
        $callSource = self::CALL_SOURCE;
        $submissionStatus = self::shownStatus('a');
        $callStatus = self::shownStatus('cta');
        $callWasSent = self::callWasSent('cta', 'attributed', 'annotations');
        $stage = self::stage('leads');

        DB::statement(<<<SQL
            CREATE OR REPLACE VIEW marketing.potential_conversions_view AS
            SELECT
                leads.*,
                {$stage} AS stage
            FROM (
                SELECT
                    submissions.id,
                    '{$formSource}'::text                 AS source,
                    submissions.name,
                    submissions.email,
                    submissions.reason,
                    submissions.customer_type,
                    submissions.order_number,
                    submissions.quantity,
                    submissions.product,
                    submissions.shopwired_customer_id,
                    submissions.gclid,
                    submissions.msclkid,
                    submissions.fbclid,
                    submissions.utm_source,
                    submissions.utm_medium,
                    submissions.utm_campaign,
                    submissions.page_url,
                    submissions.created_at,
                    annotations.is_potential_quote,
                    annotations.notes,
                    annotations.quoted_at,
                    lead_action.status           AS lead_status,
                    quote_action.status          AS quote_status,
                    helpscout_action.external_id AS helpscout_external_id,
                    annotations.dismissed_at,
                    (submissions.gclid IS NOT NULL
                        OR submissions.msclkid IS NOT NULL
                        OR submissions.fbclid IS NOT NULL) AS has_ad_id,
                    NULL::text                   AS caller_phone_number,
                    (lead_action.status IS NOT NULL OR quote_action.status IS NOT NULL) AS was_sent
                FROM public_ingest.contact_submissions submissions
                LEFT JOIN marketing.potential_conversion_annotations annotations
                    ON annotations.source_id = submissions.id
                LEFT JOIN LATERAL (
                    SELECT
                        {$submissionStatus} AS status
                    FROM customer_service.contact_submission_actions a
                    WHERE a.contact_submission_id = submissions.id
                      AND a.action_type = '{$leadActionType}'
                ) lead_action ON TRUE
                LEFT JOIN LATERAL (
                    SELECT
                        {$submissionStatus} AS status
                    FROM customer_service.contact_submission_actions a
                    WHERE a.contact_submission_id = submissions.id
                      AND a.action_type = '{$quoteActionType}'
                ) quote_action ON TRUE
                LEFT JOIN customer_service.contact_submission_actions helpscout_action
                    ON helpscout_action.contact_submission_id = submissions.id
                   AND helpscout_action.action_type = '{$helpscoutActionType}'

                UNION ALL

                SELECT
                    attributed.call_id                          AS id,
                    '{$callSource}'::text                                AS source,
                    NULL::text                                  AS name,
                    NULL::text                                  AS email,
                    NULL::text                                  AS reason,
                    NULL::text                                  AS customer_type,
                    NULL::text                                  AS order_number,
                    NULL::integer                               AS quantity,
                    NULL::jsonb                                 AS product,
                    NULL::text                                  AS shopwired_customer_id,
                    attributed.gclid,
                    attributed.msclkid,
                    attributed.fbclid,
                    attributed.utm_source,
                    attributed.utm_medium,
                    attributed.utm_campaign,
                    NULL::text                                  AS page_url,
                    attributed.call_created_at                  AS created_at,
                    annotations.is_potential_quote,
                    annotations.notes,
                    annotations.quoted_at,
                    lead_action.status                          AS lead_status,
                    NULL::text                                  AS quote_status,
                    attributed.helpscout_conversation_id::text  AS helpscout_external_id,
                    annotations.dismissed_at,
                    (attributed.gclid IS NOT NULL
                        OR attributed.msclkid IS NOT NULL
                        OR attributed.fbclid IS NOT NULL)       AS has_ad_id,
                    attributed.caller_phone_number,
                    lead_action.was_sent
                FROM (
                    SELECT
                        calls.id                                       AS call_id,
                        visits.id                                      AS visit_id,
                        visits.gclid,
                        visits.msclkid,
                        visits.fbclid,
                        visits.utm_source,
                        visits.utm_medium,
                        visits.utm_campaign,
                        calls.caller_phone_number,
                        calls.helpscout_conversation_id,
                        calls.created_at                               AS call_created_at,
                        COUNT(*) OVER (PARTITION BY calls.id)          AS visit_match_count
                    FROM customer_service.call_tracking_calls calls
                    INNER JOIN customer_service.call_tracking_visits visits
                        ON visits.tracking_number_shown = calls.tracking_number_dialled
                       AND calls.created_at >= visits.created_at
                       AND calls.created_at <  COALESCE(visits.last_seen_at, visits.created_at) + INTERVAL '{$attributionWindow}'
                ) attributed
                LEFT JOIN marketing.potential_conversion_annotations annotations
                    ON annotations.source_id = attributed.call_id
                LEFT JOIN LATERAL (
                    SELECT
                        {$callStatus} AS status,
                        {$callWasSent} AS was_sent
                    FROM customer_service.call_tracking_actions cta
                    WHERE cta.call_tracking_visit_id = attributed.visit_id
                ) lead_action ON TRUE
                WHERE attributed.visit_match_count = 1
            ) leads
        SQL);
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Migration 2026_12_23_000000 is irreversible: the previous view definition lives in 2026_12_22_300001.',
        );
    }

    private static function shownStatus(string $actions): string
    {
        $cases = array_map(
            static fn(string $status): string => "WHEN bool_or({$actions}.status = '{$status}') THEN '{$status}'",
            self::STATUS_PRECEDENCE,
        );

        return 'CASE ' . implode(' ', $cases) . ' END';
    }

    /**
     * Calls on one visit share a lead_status, so this tells which of them was sent. Older actions name no call; there,
     * a quote answer marks the sent call, because sending always sets one.
     */
    private static function callWasSent(string $actions, string $calls, string $annotations): string
    {
        return "COALESCE(bool_or({$actions}.call_tracking_call_id = {$calls}.call_id"
            . " OR ({$actions}.call_tracking_call_id IS NULL AND {$annotations}.is_potential_quote IS NOT NULL)), FALSE)";
    }

    /** The first matching line wins, and the ELSE leaves no combination without a stage. */
    private static function stage(string $leads): string
    {
        $failedStatus = self::FAILED_STATUS;
        $completedStatus = self::COMPLETED_STATUS;
        $sendingStatuses = "'" . implode("', '", self::SENDING_STATUSES) . "'";
        $callSource = self::CALL_SOURCE;
        $triage = self::TRIAGE_STAGE;
        $awaitingQuote = self::AWAITING_QUOTE_STAGE;
        $failed = self::FAILED_STAGE;
        $completed = self::COMPLETED_STAGE;
        $dismissed = self::DISMISSED_STAGE;

        return <<<SQL
            CASE
                    WHEN {$leads}.dismissed_at IS NOT NULL AND NOT {$leads}.was_sent THEN '{$dismissed}'
                    WHEN {$leads}.lead_status = '{$failedStatus}' OR {$leads}.quote_status = '{$failedStatus}' THEN '{$failed}'
                    WHEN {$leads}.lead_status IN ({$sendingStatuses}) THEN '{$triage}'
                    WHEN {$leads}.quote_status = '{$completedStatus}' THEN '{$completed}'
                    WHEN {$leads}.quote_status IN ({$sendingStatuses}) THEN '{$awaitingQuote}'
                    WHEN {$leads}.lead_status = '{$completedStatus}'
                        AND ({$leads}.source = '{$callSource}' OR {$leads}.is_potential_quote IS FALSE) THEN '{$completed}'
                    WHEN {$leads}.lead_status = '{$completedStatus}' THEN '{$awaitingQuote}'
                    ELSE '{$triage}'
                END
            SQL;
    }
};
