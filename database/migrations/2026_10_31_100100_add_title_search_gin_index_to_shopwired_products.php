<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_shopwired_products_title_search_gin
            ON shopwired.products USING GIN (to_tsvector('english', title))
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS shopwired.idx_shopwired_products_title_search_gin');
    }
};
