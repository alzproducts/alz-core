<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if ($this->tableExists('public', 'profiles')) {
            return;
        }

        $this->createTable();
        $this->createIndexes();
        $this->grantPermissions();
        $this->createRlsPolicies();
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS public.profiles CASCADE');
    }

    private function createTable(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE public.profiles (
                id uuid NOT NULL,
                updated_at timestamp with time zone,
                first_name text NOT NULL,
                last_name text,
                avatar_url text,
                last_sign_in timestamp with time zone,
                created_at timestamp with time zone DEFAULT now(),
                role user_role NOT NULL DEFAULT 'unauthorized'::user_role,
                is_approved boolean NOT NULL DEFAULT false
            )
        SQL);

        DB::statement('ALTER TABLE public.profiles ENABLE ROW LEVEL SECURITY');
    }

    private function createIndexes(): void
    {
        DB::statement('CREATE UNIQUE INDEX profiles_pkey ON public.profiles USING btree (id)');
        DB::statement('ALTER TABLE public.profiles ADD CONSTRAINT profiles_pkey PRIMARY KEY USING INDEX profiles_pkey');
    }

    private function grantPermissions(): void
    {
        $roles = ['anon', 'authenticated', 'service_role'];
        $permissions = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'];

        foreach ($roles as $role) {
            foreach ($permissions as $permission) {
                DB::statement("GRANT {$permission} ON TABLE public.profiles TO {$role}");
            }
        }
    }

    private function createRlsPolicies(): void
    {
        DB::statement(<<<'SQL'
            CREATE POLICY "Profiles are viewable by authenticated users."
            ON public.profiles
            AS PERMISSIVE
            FOR SELECT
            TO authenticated
            USING ((( SELECT auth.role() AS role) = 'authenticated'::text))
        SQL);

        DB::statement(<<<'SQL'
            CREATE POLICY "Users can insert their own profile."
            ON public.profiles
            AS PERMISSIVE
            FOR INSERT
            TO authenticated
            WITH CHECK ((( SELECT auth.uid() AS uid) = id))
        SQL);

        DB::statement(<<<'SQL'
            CREATE POLICY "Users can update their own profiles"
            ON public.profiles
            AS PERMISSIVE
            FOR UPDATE
            TO authenticated
            USING ((( SELECT auth.uid() AS uid) = id))
        SQL);
    }

    private function tableExists(string $schema, string $table): bool
    {
        $result = DB::selectOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1 FROM information_schema.tables
                WHERE table_schema = ? AND table_name = ?
            ) as exists
        SQL, [$schema, $table]);

        return $result->exists;
    }
};
