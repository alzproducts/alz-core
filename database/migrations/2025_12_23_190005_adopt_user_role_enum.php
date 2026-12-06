<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $typeExists = DB::selectOne(
            "SELECT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'user_role') as exists",
        );

        if ($typeExists->exists) {
            return;
        }

        DB::statement("CREATE TYPE public.user_role AS ENUM ('unauthorized', 'guest', 'standard', 'admin', 'superadmin')");
    }

    public function down(): void
    {
        $isUsed = DB::selectOne(
            "SELECT EXISTS (
                SELECT 1 FROM information_schema.columns
                WHERE udt_name = 'user_role'
            ) as exists",
        );

        if (! $isUsed->exists) {
            DB::statement('DROP TYPE IF EXISTS public.user_role');
        }
    }
};
