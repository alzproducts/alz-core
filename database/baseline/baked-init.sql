-- Run by compose.local.yaml's pgsql-init on every boot of bin/stack's baked Postgres, as supabase_admin over loopback.
-- The baked roles hold the bake's discarded password; this sets the stack's own from POSTGRES_PASSWORD.
\set pgpass `echo "$POSTGRES_PASSWORD"`

ALTER ROLE postgres WITH PASSWORD :'pgpass';
ALTER ROLE supabase_admin WITH PASSWORD :'pgpass';
ALTER ROLE supabase_auth_admin WITH PASSWORD :'pgpass';

-- intentional: Realtime's janitor makes these daily partitions, but no Realtime server runs here, and the bake's
-- partitions cover only the days around the bake.
DO $$
DECLARE
    day date;
BEGIN
    FOR day IN SELECT generate_series(0, 4) + (now() AT TIME ZONE 'utc')::date - 1 LOOP
        EXECUTE format(
            'CREATE TABLE IF NOT EXISTS realtime.%I PARTITION OF realtime.messages FOR VALUES FROM (%L) TO (%L)',
            'messages_' || to_char(day, 'YYYY_MM_DD'), day, day + 1
        );
    END LOOP;
END
$$;
