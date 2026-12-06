<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $schemaExists = DB::selectOne(
            "SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = 'shopwired') as exists",
        );

        if ($schemaExists === null || ! $schemaExists->exists) {
            return;
        }

        DB::statement('GRANT USAGE ON SCHEMA shopwired TO authenticated, service_role');

        DB::statement('GRANT ALL ON ALL TABLES IN SCHEMA shopwired TO service_role');
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA shopwired TO authenticated');

        DB::statement('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA shopwired TO service_role');
        DB::statement('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA shopwired TO authenticated');

        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA shopwired GRANT ALL ON TABLES TO service_role');
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA shopwired GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO authenticated');
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA shopwired GRANT USAGE, SELECT ON SEQUENCES TO service_role');
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA shopwired GRANT USAGE, SELECT ON SEQUENCES TO authenticated');
    }

    public function down(): void
    {
        $schemaExists = DB::selectOne(
            "SELECT EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = 'shopwired') as exists",
        );

        if ($schemaExists === null || ! $schemaExists->exists) {
            return;
        }

        $this->safeRevoke('ALTER DEFAULT PRIVILEGES IN SCHEMA shopwired REVOKE ALL ON TABLES FROM service_role');
        $this->safeRevoke('ALTER DEFAULT PRIVILEGES IN SCHEMA shopwired REVOKE ALL ON TABLES FROM authenticated');
        $this->safeRevoke('ALTER DEFAULT PRIVILEGES IN SCHEMA shopwired REVOKE ALL ON SEQUENCES FROM service_role');
        $this->safeRevoke('ALTER DEFAULT PRIVILEGES IN SCHEMA shopwired REVOKE ALL ON SEQUENCES FROM authenticated');

        $this->safeRevoke('REVOKE ALL ON ALL TABLES IN SCHEMA shopwired FROM service_role, authenticated');
        $this->safeRevoke('REVOKE ALL ON ALL SEQUENCES IN SCHEMA shopwired FROM service_role, authenticated');

        $this->safeRevoke('REVOKE USAGE ON SCHEMA shopwired FROM authenticated, service_role');
    }

    private function safeRevoke(string $sql): void
    {
        try {
            DB::statement($sql);
        } catch (Exception) {
        }
    }
};
