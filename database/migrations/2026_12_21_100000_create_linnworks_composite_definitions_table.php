<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // intentional: no foreign key to linnworks.stock_items — a definition can name an item the stock sync has not stored.
        Schema::create('linnworks.composite_definitions', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('pack_stock_item_id');
            $table->uuid('component_stock_item_id')->index();
            $table->decimal('quantity', 12, 4);
            $table->timestampsTz();
            $table->unique(['pack_stock_item_id', 'component_stock_item_id'], 'composite_definitions_pack_component_unique');
        });

        // intentional: the linnworks default privileges grant DML to authenticated; only the sync writes this table,
        // and agent_readonly reads it through its own column grants.
        DB::statement('REVOKE ALL ON linnworks.composite_definitions FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists('linnworks.composite_definitions');
    }
};
