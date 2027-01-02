<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Database;

/**
 * Names the schemas alz-core owns from the catalogue, so a schema added later is checked without being listed.
 */
trait ReadsApplicationSchemas
{
    /** A condition on pg_namespace n: leaves out the schemas that Postgres, Supabase and its CLI own. */
    private const string IS_APPLICATION_SCHEMA = <<<'SQL'
        n.nspname !~ '^pg_'
        AND n.nspname NOT IN ('information_schema', 'extensions', 'supabase_migrations', '_realtime')
        AND pg_get_userbyid(n.nspowner) !~ '^(supabase_|pgbouncer$)'
        SQL;
}
