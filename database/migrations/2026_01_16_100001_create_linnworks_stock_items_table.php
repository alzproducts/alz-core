<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('linnworks.stock_items', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->string('stock_item_id', 64)->unique();

            $table->string('item_number', 255)->index();
            $table->string('item_title', 500);
            $table->string('barcode', 100)->nullable();

            $table->integer('quantity')->nullable();
            $table->integer('available')->nullable();
            $table->integer('in_order')->nullable();
            $table->integer('due')->nullable();
            $table->integer('minimum_level')->nullable();

            $table->decimal('purchase_price', 12, 4)->nullable();
            $table->decimal('retail_price', 12, 4)->nullable();
            $table->decimal('tax_rate', 8, 4)->nullable();

            $table->decimal('weight', 12, 4)->nullable();
            $table->string('weight_unit', 20)->nullable();

            $table->decimal('height', 12, 4)->nullable();
            $table->decimal('width', 12, 4)->nullable();
            $table->decimal('depth', 12, 4)->nullable();

            $table->boolean('is_composite')->default(false);

            $table->timestampTz('linnworks_created_at')->nullable();

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('linnworks.stock_items');
    }
};
