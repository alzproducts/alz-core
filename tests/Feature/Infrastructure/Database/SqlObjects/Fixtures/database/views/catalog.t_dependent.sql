CREATE VIEW catalog.t_dependent AS SELECT id, label FROM catalog.t_base;

REVOKE ALL ON catalog.t_dependent FROM PUBLIC, anon, authenticated, service_role;
