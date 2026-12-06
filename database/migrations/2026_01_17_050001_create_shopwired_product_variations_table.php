<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.product_variations', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->uuid('product_id');
            $table->foreign('product_id')
                ->references('id')
                ->on('shopwired.products')
                ->cascadeOnDelete();

            $table->integer('product_external_id');
            $table->integer('external_id');

            $table->unique(['product_external_id', 'external_id']);

            $table->string('sku', 100)->nullable();

            $table->decimal('price', 14, 6)->nullable();
            $table->decimal('cost_price', 14, 6)->nullable();
            $table->decimal('sale_price', 14, 6)->nullable();

            $table->integer('stock');

            $table->decimal('weight', 10, 4)->nullable();

            $table->string('gtin', 50)->nullable();
            $table->string('mpn', 100)->nullable();
            $table->smallInteger('image_index')->nullable();

            $table->jsonb('options');

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('product_id');
            $table->index('product_external_id');
        });

        DB::statement('
            CREATE UNIQUE INDEX product_variations_sku_unique
            ON shopwired.product_variations (sku)
            WHERE sku IS NOT NULL
        ');

        DB::statement('
            CREATE UNIQUE INDEX product_variations_gtin_unique
            ON shopwired.product_variations (gtin)
            WHERE gtin IS NOT NULL
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.product_variations');
    }
};
