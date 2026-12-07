<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Serves the related-orders walks' text comparisons of external_id with linnworks.orders.secondary_reference,
 * which the plain external_id index cannot (2026_12_05_200000_create_catalog_shopwired_linnworks_related_orders_between_function.php).
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE INDEX IF NOT EXISTS idx_shopwired_orders_external_id_text ON shopwired.orders ((external_id::text))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS shopwired.idx_shopwired_orders_external_id_text');
    }
};
