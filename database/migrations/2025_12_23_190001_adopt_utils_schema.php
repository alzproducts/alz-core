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
            DB::statement('DROP SCHEMA IF EXISTS utils');
        }
    }
};
