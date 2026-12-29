CREATE VIEW catalog.t_base AS SELECT 1 AS id, 'one'::text AS label;

REVOKE ALL ON catalog.t_base FROM PUBLIC, anon, authenticated, service_role;
