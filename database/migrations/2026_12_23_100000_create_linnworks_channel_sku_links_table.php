<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // intentional: no foreign key to linnworks.stock_items — a link can name an item the stock sync has not stored.
        Schema::create('linnworks.channel_sku_links', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('stock_item_id')->nullable();
            $table->text('source');
            $table->text('sub_source');
            $table->text('channel_sku');
            $table->timestampsTz();
            $table->unique(['stock_item_id', 'source', 'sub_source', 'channel_sku'], 'channel_sku_links_item_channel_sku_unique')->nullsNotDistinct();
        });

        // intentional: the linnworks default privileges grant DML to authenticated; only the sync writes this table,
        // and agent_readonly reads it through its own column grants.
        DB::statement('REVOKE ALL ON linnworks.channel_sku_links FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists('linnworks.channel_sku_links');
    }
};
