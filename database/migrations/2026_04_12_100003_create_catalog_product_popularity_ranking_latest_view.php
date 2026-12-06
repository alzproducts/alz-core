<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE VIEW catalog.product_popularity_ranking_latest AS
            SELECT *
            FROM catalog.product_popularity_snapshots
            WHERE snapshot_date = (SELECT MAX(snapshot_date) FROM catalog.product_popularity_snapshots)
            ORDER BY final_score DESC
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS catalog.product_popularity_ranking_latest');
    }
};
