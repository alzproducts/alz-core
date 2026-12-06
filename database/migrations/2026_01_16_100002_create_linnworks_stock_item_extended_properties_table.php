<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('linnworks.stock_item_extended_properties', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->string('stock_item_id', 64)->index();

            $table->string('pk_row_id', 64);

            $table->string('property_name', 255)->index();
            $table->text('property_value');
            $table->string('property_type', 50);

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index(['stock_item_id', 'property_name'], 'idx_stock_item_property');

            $table->foreign('stock_item_id')
                ->references('stock_item_id')
                ->on('linnworks.stock_items')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('linnworks.stock_item_extended_properties');
    }
};
