-- Known limits of the Agent database login, for information: run it as that role (bin/agent-db -f <this file>).
-- Each row is a large-object write function the current role can execute through PUBLIC. supabase_admin owns
-- them, so a REVOKE by postgres is a no-op; the role's pgaudit read log is the detection. See
-- docs/guides/agent-production-reads.md.
SELECT 'large-object write' AS kind,
       p.oid::regprocedure AS object,
       pg_get_userbyid(p.proowner) AS owner
FROM pg_proc p
WHERE p.pronamespace = 'pg_catalog'::regnamespace
  AND p.proname IN (
      'lo_create', 'lo_creat', 'lo_from_bytea', 'lo_import', 'lowrite', 'lo_put',
      'lo_truncate', 'lo_truncate64', 'lo_unlink'
  )
  AND has_function_privilege(p.oid, 'EXECUTE')
ORDER BY 2::text;
