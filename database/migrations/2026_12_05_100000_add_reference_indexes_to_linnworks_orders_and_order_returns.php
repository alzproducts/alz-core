<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Serves the ranged related-orders walk's lookups: its reference matches on linnworks.orders and
 * its return-row edges by new order.
 */
return new class extends Migration {
    private const array INDEXES = [
        'idx_linnworks_orders_secondary_reference' => 'linnworks.orders (secondary_reference)',
        'idx_linnworks_orders_reference_num' => 'linnworks.orders (reference_num)',
        'idx_linnworks_order_returns_fk_new_order_id' => 'linnworks.order_returns (fk_new_order_id)',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $target) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$target}");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("DROP INDEX IF EXISTS linnworks.{$name}");
        }
    }
};
