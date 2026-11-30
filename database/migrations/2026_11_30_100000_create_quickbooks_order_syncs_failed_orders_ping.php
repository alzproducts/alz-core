<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sends a data-free Realtime Broadcast on private topic `quickbooks:failed-orders` whenever an update moves a
 * `quickbooks.order_syncs` row into or out of `failed`, and lets approved Staff-tier users with `aal2` receive it.
 *
 * Re-runnable: the function uses CREATE OR REPLACE, and the trigger and policy are dropped and re-created.
 *
 * @depends 2026_11_21_200000_create_quickbooks_order_sync_schema
 */
return new class extends Migration {
    private const string TOPIC = 'quickbooks:failed-orders';

    public function up(): void
    {
        $this->assertRealtimeGrants();
        $this->createPingFunction();
        $this->createPingTrigger();
        $this->createStaffPolicy();
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS quickbooks_failed_orders_staff_select ON realtime.messages');
        DB::statement('DROP TRIGGER IF EXISTS order_syncs_failed_orders_ping ON quickbooks.order_syncs');
        DB::statement('DROP FUNCTION IF EXISTS quickbooks.send_failed_orders_ping()');
    }

    /**
     * intentional: the SECURITY DEFINER trigger sends as the migrating role, so a production role without these grants
     * fails the deploy instead of silently sending nothing.
     */
    private function assertRealtimeGrants(): void
    {
        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF NOT has_function_privilege(current_user, 'realtime.send(jsonb, text, text, boolean)', 'EXECUTE') THEN
                    RAISE EXCEPTION '% lacks EXECUTE on realtime.send(jsonb, text, text, boolean)', current_user;
                END IF;

                IF NOT has_table_privilege(current_user, 'realtime.messages', 'INSERT') THEN
                    RAISE EXCEPTION '% lacks INSERT on realtime.messages', current_user;
                END IF;
            END
            $$
        SQL);
    }

    /**
     * intentional: realtime.send catches only errors raised inside its body; a call failing before it runs (revoked
     * EXECUTE, changed signature) would otherwise abort the order sync write.
     */
    private function createPingFunction(): void
    {
        $topic = self::TOPIC;

        DB::statement(<<<SQL
            CREATE OR REPLACE FUNCTION quickbooks.send_failed_orders_ping()
            RETURNS trigger
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = ''
            AS \$\$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM old_rows WHERE status = 'failed')
                    AND NOT EXISTS (SELECT 1 FROM new_rows WHERE status = 'failed')
                THEN
                    RETURN NULL;
                END IF;

                BEGIN
                    PERFORM realtime.send('{}'::jsonb, 'changed', '{$topic}', true);
                EXCEPTION WHEN OTHERS THEN
                    RAISE WARNING 'quickbooks failed-orders ping not sent: %', SQLERRM;
                    RETURN NULL;
                END;

                RETURN NULL;
            END;
            \$\$
        SQL);

        DB::statement('ALTER FUNCTION quickbooks.send_failed_orders_ping() OWNER TO postgres');
        DB::statement('REVOKE ALL ON FUNCTION quickbooks.send_failed_orders_ping() FROM PUBLIC');
    }

    private function createPingTrigger(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS order_syncs_failed_orders_ping ON quickbooks.order_syncs');
        DB::statement(<<<'SQL'
            CREATE TRIGGER order_syncs_failed_orders_ping
                AFTER UPDATE ON quickbooks.order_syncs
                REFERENCING OLD TABLE AS old_rows NEW TABLE AS new_rows
                FOR EACH STATEMENT EXECUTE FUNCTION quickbooks.send_failed_orders_ping()
        SQL);
    }

    /**
     * The role list mirrors RoleTier::Staff; a test ties the two together.
     */
    private function createStaffPolicy(): void
    {
        $topic = self::TOPIC;

        DB::statement('DROP POLICY IF EXISTS quickbooks_failed_orders_staff_select ON realtime.messages');
        DB::statement(<<<SQL
            CREATE POLICY quickbooks_failed_orders_staff_select ON realtime.messages
                AS PERMISSIVE FOR SELECT TO authenticated
                USING (
                    extension = 'broadcast'
                    AND realtime.topic() = '{$topic}'
                    AND (auth.jwt() ->> 'aal') = 'aal2'
                    AND (auth.jwt() -> 'app_metadata' -> 'is_approved') = 'true'::jsonb
                    AND (auth.jwt() -> 'app_metadata' ->> 'role_name') IN ('standard', 'manager', 'admin')
                )
        SQL);
    }
};
