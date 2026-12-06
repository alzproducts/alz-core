<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_catalog_products_view_title_search_gin
            ON catalog.products_view USING GIN (to_tsvector('english', title))
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS catalog.idx_catalog_products_view_title_search_gin');
    }
};
