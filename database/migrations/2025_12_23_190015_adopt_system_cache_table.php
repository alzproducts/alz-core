<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (! $this->tableExists('public', 'system_cache')) {
            DB::statement(<<<'SQL'
                CREATE TABLE public.system_cache (
                    key TEXT PRIMARY KEY,
                    value JSONB NOT NULL,
                    expires_at TIMESTAMPTZ NOT NULL,
                    created_at TIMESTAMPTZ DEFAULT NOW(),
                    updated_at TIMESTAMPTZ DEFAULT NOW()
                )
            SQL);

            DB::statement("COMMENT ON TABLE public.system_cache IS 'System-level cache for API sessions and other critical data with automatic expiration. Used for dual-store persistence pattern where KV cache is primary and this table serves as reliable backup.'");
            DB::statement("COMMENT ON COLUMN public.system_cache.key IS 'Unique identifier for the cached item (e.g., \"linnworks:session\")'");
            DB::statement("COMMENT ON COLUMN public.system_cache.value IS 'JSON data stored in the cache, structure varies by key type'");
            DB::statement("COMMENT ON COLUMN public.system_cache.expires_at IS 'Timestamp when this cache entry expires and should be deleted'");
            DB::statement("COMMENT ON COLUMN public.system_cache.created_at IS 'Timestamp when the cache entry was first created'");
            DB::statement("COMMENT ON COLUMN public.system_cache.updated_at IS 'Timestamp when the cache entry was last updated (managed by trigger)'");

            DB::statement('ALTER TABLE public.system_cache ENABLE ROW LEVEL SECURITY');
        }

        $this->createIndexIfNotExists(
            'idx_system_cache_expires_at',
            'CREATE INDEX idx_system_cache_expires_at ON public.system_cache(expires_at)',
        );

        $this->createIndexIfNotExists(
            'idx_system_cache_key_expires_at',
            'CREATE INDEX idx_system_cache_key_expires_at ON public.system_cache(key, expires_at)',
        );

        $this->createTriggerIfNotExists(
            'public.system_cache',
            'update_system_cache_timestamp',
            <<<'SQL'
                CREATE TRIGGER update_system_cache_timestamp
                BEFORE UPDATE ON public.system_cache
                FOR EACH ROW EXECUTE FUNCTION public.update_timestamp()
            SQL,
        );
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS update_system_cache_timestamp ON public.system_cache');

        DB::statement('DROP TABLE IF EXISTS public.system_cache CASCADE');
    }

    private function tableExists(string $schema, string $table): bool
    {
        return DB::selectOne(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = ? AND table_name = ?',
            [$schema, $table],
        ) !== null;
    }

    private function createIndexIfNotExists(string $indexName, string $sql): void
    {
        $exists = DB::selectOne(
            'SELECT 1 FROM pg_indexes WHERE indexname = ?',
            [$indexName],
        );

        if ($exists === null) {
            DB::statement($sql);
        }
    }

    private function createTriggerIfNotExists(string $table, string $triggerName, string $sql): void
    {
        [$schema, $tableName] = explode('.', $table);

        $exists = DB::selectOne(
            'SELECT 1 FROM information_schema.triggers WHERE event_object_schema = ? AND event_object_table = ? AND trigger_name = ?',
            [$schema, $tableName, $triggerName],
        );

        if ($exists === null) {
            DB::statement($sql);
        }
    }
};
