<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $schemaExists = DB::selectOne(
            "SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = 'utils') as exists",
        );

        if ($schemaExists->exists) {
            return;
        }

        DB::statement('CREATE SCHEMA IF NOT EXISTS utils');
    }

    public function down(): void
    {
        $hasFunctions = DB::selectOne(
            "SELECT EXISTS (SELECT 1 FROM information_schema.routines WHERE routine_schema = 'utils') as exists",
        );

        if (! $hasFunctions->exists) {
            $this->safeRevoke('ALTER DEFAULT PRIVILEGES IN SCHEMA utils REVOKE ALL ON TABLES FROM service_role');
            $this->safeRevoke('ALTER DEFAULT PRIVILEGES IN SCHEMA utils REVOKE ALL ON TABLES FROM authenticated');
            $this->safeRevoke('ALTER DEFAULT PRIVILEGES IN SCHEMA utils REVOKE ALL ON SEQUENCES FROM service_role');
            $this->safeRevoke('ALTER DEFAULT PRIVILEGES IN SCHEMA utils REVOKE ALL ON SEQUENCES FROM authenticated');

            $this->safeRevoke('REVOKE USAGE ON SCHEMA utils FROM authenticated, service_role');

            DB::statement('DROP SCHEMA IF EXISTS utils');
        }
    }

    private function safeRevoke(string $sql): void
    {
        try {
            DB::statement($sql);
        } catch (Exception) {
        }
    }
};
