-- intentional: SECURITY DEFINER so a view reader needs EXECUTE only, not SELECT on the rules table. PARALLEL SAFE
-- because the default (UNSAFE) would stop every query over catalog.orders_view from planning parallel workers.
-- The class of an email with no usable domain.
-- value UNKNOWN_CLASS = 'unknown'
-- The class of a domain no rule matches.
-- value DEFAULT_CLASS = 'business'
-- Captures the domain of a lower-cased, trimmed email; an email it does not match has no usable domain.
-- value EMAIL_DOMAIN_PATTERN = '^[^@[:space:]]+@([a-z0-9-]+(?:\.[a-z0-9-]+)+)$'
CREATE FUNCTION catalog.buyer_class_for_email(email text)
RETURNS text
LANGUAGE sql
STABLE
PARALLEL SAFE
SECURITY DEFINER
SET search_path = ''
AS $fn$
SELECT CASE
    WHEN d.domain IS NULL THEN {UNKNOWN_CLASS}
    ELSE coalesce((
        SELECT r.buyer_class
        FROM catalog.buyer_class_rules r
        WHERE CASE r.match_type
            WHEN 'exact' THEN d.domain = r.pattern
            WHEN 'subdomain' THEN right(d.domain, length(r.pattern) + 1) = '.' || r.pattern
            WHEN 'prefix' THEN left(d.domain, length(r.pattern) + 1) = r.pattern || '.'
            WHEN 'contains' THEN strpos(d.domain, r.pattern) > 0
        END
        ORDER BY r.priority, r.id
        LIMIT 1
    ), {DEFAULT_CLASS})
END
FROM (
    SELECT substring(lower(btrim(email)) FROM {EMAIL_DOMAIN_PATTERN}) AS domain
) d
$fn$;

REVOKE ALL ON FUNCTION catalog.buyer_class_for_email FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION catalog.buyer_class_for_email TO authenticated, service_role;
