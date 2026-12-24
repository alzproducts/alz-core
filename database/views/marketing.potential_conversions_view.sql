-- intentional: each status CASE shows the first of its statuses that any action has.
-- intentional: calls on one visit share a lead_status, so was_sent tells which of them was sent. Older actions name no
-- call; there, a quote answer marks the sent call, because sending always sets one.
-- intentional: the first matching stage wins, and the ELSE leaves no combination without a stage.
-- Matches call-tracking.attribution_window_hours, counted from when the visit was last shown its number.
-- value ATTRIBUTION_WINDOW = INTERVAL '6 hours'
-- value LEAD_ACTION_TYPE = 'lead_received'
-- value QUOTE_ACTION_TYPE = 'quote_issued'
-- value HELPSCOUT_ACTION_TYPE = 'helpscout'
-- value FORM_SOURCE = 'form'
-- A call has no quote step, so a sent call lead is finished.
-- value CALL_SOURCE = 'call'
-- value COMPLETED_STATUS = 'completed'
-- value FAILED_STATUS = 'failed'
-- value PROCESSING_STATUS = 'processing'
-- value PENDING_STATUS = 'pending'
-- value SENDING_STATUSES = 'pending', 'processing'
-- The four tab stages are the ContactSubmissionView values.
-- value TRIAGE_STAGE = 'triage'
-- value AWAITING_QUOTE_STAGE = 'awaiting-quote'
-- value FAILED_STAGE = 'failed'
-- value COMPLETED_STAGE = 'completed'
-- Shown in no tab; only a lead that was never sent gets it.
-- value DISMISSED_STAGE = 'dismissed'
CREATE VIEW marketing.potential_conversions_view AS
SELECT
    leads.*,
    CASE
        WHEN leads.dismissed_at IS NOT NULL AND NOT leads.was_sent THEN {DISMISSED_STAGE}
        WHEN leads.lead_status = {FAILED_STATUS} OR leads.quote_status = {FAILED_STATUS} THEN {FAILED_STAGE}
        WHEN leads.lead_status IN ({SENDING_STATUSES}) THEN {TRIAGE_STAGE}
        WHEN leads.quote_status = {COMPLETED_STATUS} THEN {COMPLETED_STAGE}
        WHEN leads.quote_status IN ({SENDING_STATUSES}) THEN {AWAITING_QUOTE_STAGE}
        WHEN leads.lead_status = {COMPLETED_STATUS}
            AND (leads.source = {CALL_SOURCE} OR leads.is_potential_quote IS FALSE) THEN {COMPLETED_STAGE}
        WHEN leads.lead_status = {COMPLETED_STATUS} THEN {AWAITING_QUOTE_STAGE}
        ELSE {TRIAGE_STAGE}
    END AS stage
FROM (
    SELECT
        submissions.id,
        {FORM_SOURCE}::text                 AS source,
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
            CASE
                WHEN bool_or(a.status = {COMPLETED_STATUS}) THEN {COMPLETED_STATUS}
                WHEN bool_or(a.status = {FAILED_STATUS}) THEN {FAILED_STATUS}
                WHEN bool_or(a.status = {PROCESSING_STATUS}) THEN {PROCESSING_STATUS}
                WHEN bool_or(a.status = {PENDING_STATUS}) THEN {PENDING_STATUS}
            END AS status
        FROM customer_service.contact_submission_actions a
        WHERE a.contact_submission_id = submissions.id
          AND a.action_type = {LEAD_ACTION_TYPE}
    ) lead_action ON TRUE
    LEFT JOIN LATERAL (
        SELECT
            CASE
                WHEN bool_or(a.status = {COMPLETED_STATUS}) THEN {COMPLETED_STATUS}
                WHEN bool_or(a.status = {FAILED_STATUS}) THEN {FAILED_STATUS}
                WHEN bool_or(a.status = {PROCESSING_STATUS}) THEN {PROCESSING_STATUS}
                WHEN bool_or(a.status = {PENDING_STATUS}) THEN {PENDING_STATUS}
            END AS status
        FROM customer_service.contact_submission_actions a
        WHERE a.contact_submission_id = submissions.id
          AND a.action_type = {QUOTE_ACTION_TYPE}
    ) quote_action ON TRUE
    LEFT JOIN customer_service.contact_submission_actions helpscout_action
        ON helpscout_action.contact_submission_id = submissions.id
       AND helpscout_action.action_type = {HELPSCOUT_ACTION_TYPE}

    UNION ALL

    SELECT
        attributed.call_id                          AS id,
        {CALL_SOURCE}::text                                AS source,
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
           AND calls.created_at <  COALESCE(visits.last_seen_at, visits.created_at) + {ATTRIBUTION_WINDOW}
    ) attributed
    LEFT JOIN marketing.potential_conversion_annotations annotations
        ON annotations.source_id = attributed.call_id
    LEFT JOIN LATERAL (
        SELECT
            CASE
                WHEN bool_or(cta.status = {COMPLETED_STATUS}) THEN {COMPLETED_STATUS}
                WHEN bool_or(cta.status = {FAILED_STATUS}) THEN {FAILED_STATUS}
                WHEN bool_or(cta.status = {PROCESSING_STATUS}) THEN {PROCESSING_STATUS}
                WHEN bool_or(cta.status = {PENDING_STATUS}) THEN {PENDING_STATUS}
            END AS status,
            COALESCE(bool_or(
                cta.call_tracking_call_id = attributed.call_id
                OR (cta.call_tracking_call_id IS NULL AND annotations.is_potential_quote IS NOT NULL)
            ), FALSE) AS was_sent
        FROM customer_service.call_tracking_actions cta
        WHERE cta.call_tracking_visit_id = attributed.visit_id
    ) lead_action ON TRUE
    WHERE attributed.visit_match_count = 1
) leads;

REVOKE ALL ON marketing.potential_conversions_view FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON marketing.potential_conversions_view TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON marketing.potential_conversions_view TO authenticated;
