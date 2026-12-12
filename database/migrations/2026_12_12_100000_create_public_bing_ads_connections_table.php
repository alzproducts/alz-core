<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE public.bing_ads_connections (
                id                      uuid        PRIMARY KEY DEFAULT gen_random_uuid(),
                environment             text        NOT NULL UNIQUE CHECK (environment IN ('Production', 'Sandbox')),
                encrypted_refresh_token text        NOT NULL,
                seed_token_sha256       text        NOT NULL CHECK (seed_token_sha256 ~ '^[0-9a-f]{64}$'),
                created_at              timestamptz NULL,
                updated_at              timestamptz NULL
            )
        SQL);

        DB::statement('ALTER TABLE public.bing_ads_connections ENABLE ROW LEVEL SECURITY');

        // intentional: service_role bypasses RLS, so only the REVOKE keeps the token out of the Data API.
        // Skipping current_user keeps the migrating role's own access.
        DB::statement(<<<'SQL'
            DO $$
            DECLARE
                grantee text;
            BEGIN
                REVOKE ALL ON public.bing_ads_connections FROM PUBLIC;

                FOREACH grantee IN ARRAY ARRAY['anon', 'authenticated', 'service_role'] LOOP
                    IF grantee <> current_user AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = grantee) THEN
                        EXECUTE format('REVOKE ALL ON public.bing_ads_connections FROM %I', grantee);
                    END IF;
                END LOOP;
            END
            $$
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS public.bing_ads_connections');
    }
};
