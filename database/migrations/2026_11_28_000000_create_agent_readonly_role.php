<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Creates the Agent database login without LOGIN: a human enables login and sets its password in production
 * (docs/guides/agent-production-reads.md). Its grants come from database/agent-read/grants.sql, run after every
 * migrate, never from here.
 *
 * Re-runnable. down() drops the role with every privilege it holds.
 */
return new class extends Migration {
    public function up(): void
    {
        $role = 'agent_readonly';

        // intentional: an existing role is left as it is, so a re-run never undoes the human's LOGIN step.
        DB::statement(<<<SQL
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$role}') THEN
                    CREATE ROLE {$role} NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT CONNECTION LIMIT 5;
                END IF;
            END
            $$
        SQL);

        // intentional: session defaults only, which the role can SET back; the grants are the boundary.
        DB::statement("ALTER ROLE {$role} SET default_transaction_read_only = on");
        DB::statement("ALTER ROLE {$role} SET statement_timeout = '30s'");
        DB::statement("ALTER ROLE {$role} SET pgaudit.log = 'read'");
    }

    public function down(): void
    {
        $role = 'agent_readonly';

        // intentional: DROP OWNED BY needs the privileges of the role, and the non-superuser creator holds only ADMIN
        // OPTION on it; the inheriting grant goes with the role. It runs only when the role exists.
        DB::statement(<<<SQL
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '{$role}') THEN
                    GRANT {$role} TO CURRENT_USER WITH INHERIT TRUE;
                    DROP OWNED BY {$role};
                END IF;
            END
            $$
        SQL);
        DB::statement("DROP ROLE IF EXISTS {$role}");
    }
};
