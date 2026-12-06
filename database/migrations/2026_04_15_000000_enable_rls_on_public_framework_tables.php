<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private array $tables = [
        'public.cache',
        'public.cache_locks',
        'public.jobs',
        'public.job_batches',
        'public.migrations',
        'public.failed_jobs',
        'public.telescope_entries',
        'public.telescope_entries_tags',
        'public.telescope_monitoring',
        'public.sync_cursors',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if ($this->tableExists($table)) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if ($this->tableExists($table)) {
                DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
            }
        }
    }

    private function tableExists(string $qualifiedTable): bool
    {
        [$schema, $table] = explode('.', $qualifiedTable);

        return DB::selectOne(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = ? AND table_name = ?',
            [$schema, $table],
        ) !== null;
    }
};
