<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $this->grantSchemaUsage();
    }

    public function down(): void
    {
        // intentional: Supabase owns these roles and their auth grants; nothing to undo.
    }

    private function grantSchemaUsage(): void
    {
        DB::statement('GRANT USAGE ON SCHEMA public TO anon, authenticated, service_role');

        DB::statement('GRANT USAGE ON SCHEMA access TO authenticated, service_role');

        DB::statement('GRANT USAGE ON SCHEMA config TO authenticated, service_role');

        DB::statement('GRANT USAGE ON SCHEMA utils TO authenticated, service_role');

        DB::statement('GRANT USAGE ON SCHEMA auth TO anon, authenticated, service_role');
        DB::statement('GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA auth TO anon, authenticated, service_role');
    }
};
