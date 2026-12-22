<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// intentional: a first approval or first role ends no session, since the old token gives no access it should not.
return new class extends Migration {
    private const string END_SESSIONS_FUNCTION = 'utils.end_user_sessions()';

    private const string LOSES_APPROVAL = 'OLD.is_approved AND NOT NEW.is_approved';

    private const string CHANGES_ROLE = 'OLD.role_id IS DISTINCT FROM NEW.role_id';

    public function up(): void
    {
        $this->assertSessionGrants();
        $this->createEndSessionsFunction();

        $function = 'utils.end_user_sessions';

        DB::statement(sprintf(<<<'SQL'
            CREATE TRIGGER profiles_end_sessions_on_approval_loss
                AFTER UPDATE ON public.profiles
                FOR EACH ROW WHEN (%s) EXECUTE FUNCTION %s('id')
        SQL, self::LOSES_APPROVAL, $function));

        DB::statement(sprintf(<<<'SQL'
            CREATE TRIGGER user_roles_end_sessions_on_role_change
                AFTER UPDATE ON access.user_roles
                FOR EACH ROW WHEN (%s) EXECUTE FUNCTION %s('user_id')
        SQL, self::CHANGES_ROLE, $function));

        DB::statement(sprintf(<<<'SQL'
            CREATE TRIGGER user_roles_end_sessions_on_role_removal
                AFTER DELETE ON access.user_roles
                FOR EACH ROW EXECUTE FUNCTION %s('user_id')
        SQL, $function));
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS profiles_end_sessions_on_approval_loss ON public.profiles');
        DB::statement('DROP TRIGGER IF EXISTS user_roles_end_sessions_on_role_change ON access.user_roles');
        DB::statement('DROP TRIGGER IF EXISTS user_roles_end_sessions_on_role_removal ON access.user_roles');
        DB::statement('DROP FUNCTION IF EXISTS ' . self::END_SESSIONS_FUNCTION);
    }

    /**
     * intentional: without these grants the triggers would fail every revoke and role change, so the deploy fails instead.
     */
    private function assertSessionGrants(): void
    {
        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF NOT (has_table_privilege('postgres', 'auth.sessions', 'SELECT')
                    AND has_table_privilege('postgres', 'auth.sessions', 'DELETE'))
                THEN
                    RAISE EXCEPTION 'postgres needs SELECT and DELETE on auth.sessions';
                END IF;
            END
            $$
        SQL);
    }

    private function createEndSessionsFunction(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION utils.end_user_sessions()
            RETURNS trigger
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = ''
            AS $$
            DECLARE
                user_id_column constant text := TG_ARGV[0];
            BEGIN
                DELETE FROM auth.sessions s WHERE s.user_id = (to_jsonb(OLD) ->> user_id_column)::uuid;
                RETURN NULL;
            END;
            $$
        SQL);

        DB::statement('ALTER FUNCTION ' . self::END_SESSIONS_FUNCTION . ' OWNER TO postgres');
        DB::statement('REVOKE ALL ON FUNCTION ' . self::END_SESSIONS_FUNCTION . ' FROM PUBLIC, anon, authenticated, service_role');
    }
};
