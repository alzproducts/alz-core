<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `realtime.topic()` is the topic the session joined, not the row's.
 */
return new class extends Migration {
    private const string TOPIC = 'quickbooks:failed-orders';

    public function up(): void
    {
        $topic = self::TOPIC;

        DB::statement('DROP POLICY IF EXISTS quickbooks_failed_orders_staff_select ON realtime.messages');
        DB::statement(<<<SQL
            CREATE POLICY quickbooks_failed_orders_staff_select ON realtime.messages
                AS PERMISSIVE FOR SELECT TO authenticated
                USING (
                    extension = 'broadcast'
                    AND realtime.topic() = '{$topic}'
                    AND topic = realtime.topic()
                    AND (auth.jwt() ->> 'aal') = 'aal2'
                    AND (auth.jwt() -> 'app_metadata' -> 'is_approved') = 'true'::jsonb
                    AND (auth.jwt() -> 'app_metadata' ->> 'role_name') IN ('standard', 'manager', 'admin')
                )
        SQL);
    }

    public function down(): void
    {
        throw new LogicException('forward-only');
    }
};
