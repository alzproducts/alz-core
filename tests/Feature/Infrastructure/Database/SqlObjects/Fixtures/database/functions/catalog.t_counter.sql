CREATE FUNCTION catalog.t_counter(step integer) RETURNS integer LANGUAGE sql AS $$ SELECT step + 1 $$;

COMMENT ON FUNCTION catalog.t_counter IS 'Reads neither catalog.t_base nor catalog.t_dependent.';

REVOKE ALL ON FUNCTION catalog.t_counter FROM PUBLIC, anon, authenticated, service_role;
