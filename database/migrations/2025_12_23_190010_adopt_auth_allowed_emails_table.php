<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if ($this->tableExists('public', 'auth_allowed_emails')) {
            return;
        }

        $this->createTable();
        $this->createIndexes();
        $this->createConstraints();
        $this->grantPermissions();
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS public.auth_allowed_emails CASCADE');
    }

    private function createTable(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE public.auth_allowed_emails (
                id uuid NOT NULL DEFAULT gen_random_uuid(),
                email text NOT NULL,
                added_by uuid,
                created_at timestamp with time zone DEFAULT now()
            )
        SQL);

        DB::statement('ALTER TABLE public.auth_allowed_emails ENABLE ROW LEVEL SECURITY');
    }

    private function createIndexes(): void
    {
        DB::statement('CREATE INDEX auth_allowed_emails_added_by_idx ON public.auth_allowed_emails USING btree (added_by)');

        DB::statement('CREATE UNIQUE INDEX auth_allowed_emails_email_key ON public.auth_allowed_emails USING btree (email)');

        DB::statement('CREATE UNIQUE INDEX auth_allowed_emails_pkey ON public.auth_allowed_emails USING btree (id)');
        DB::statement('ALTER TABLE public.auth_allowed_emails ADD CONSTRAINT auth_allowed_emails_pkey PRIMARY KEY USING INDEX auth_allowed_emails_pkey');
    }

    private function createConstraints(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE public.auth_allowed_emails
            ADD CONSTRAINT auth_allowed_emails_added_by_fkey
            FOREIGN KEY (added_by) REFERENCES profiles(id) NOT VALID
        SQL);
        DB::statement('ALTER TABLE public.auth_allowed_emails VALIDATE CONSTRAINT auth_allowed_emails_added_by_fkey');

        DB::statement('ALTER TABLE public.auth_allowed_emails ADD CONSTRAINT auth_allowed_emails_email_key UNIQUE USING INDEX auth_allowed_emails_email_key');

        DB::statement(<<<'SQL'
            ALTER TABLE public.auth_allowed_emails
            ADD CONSTRAINT email_or_domain_required CHECK ((email IS NOT NULL)) NOT VALID
        SQL);
        DB::statement('ALTER TABLE public.auth_allowed_emails VALIDATE CONSTRAINT email_or_domain_required');
    }

    private function grantPermissions(): void
    {
        $roles = ['anon', 'authenticated', 'service_role'];
        $permissions = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'];

        foreach ($roles as $role) {
            foreach ($permissions as $permission) {
                DB::statement("GRANT {$permission} ON TABLE public.auth_allowed_emails TO {$role}");
            }
        }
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
