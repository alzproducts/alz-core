<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.products', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->integer('external_id')->unique();

            $table->string('sku', 100)->nullable();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('slug', 255);
            $table->string('url', 500);

            $table->decimal('price', 14, 6);
            $table->decimal('cost_price', 14, 6)->nullable();
            $table->decimal('sale_price', 14, 6)->nullable();
            $table->decimal('compare_price', 14, 6)->nullable();

            $table->integer('stock')->nullable();

            $table->boolean('is_active');
            $table->boolean('vat_exclusive');
            $table->boolean('vat_relief');

            $table->decimal('weight', 10, 4)->nullable();

            $table->string('meta_title', 255)->nullable();
            $table->text('meta_description')->nullable();

            $table->string('gtin', 50)->nullable();

            $table->jsonb('category_ids');
            $table->jsonb('images');
            $table->jsonb('custom_fields');

            $table->timestampTz('shopwired_created_at');
            $table->timestampTz('shopwired_updated_at');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('is_active');
            $table->index('shopwired_updated_at');
        });

        DB::statement('
            CREATE UNIQUE INDEX products_sku_unique
            ON shopwired.products (sku)
            WHERE sku IS NOT NULL
        ');

        DB::statement('
            CREATE UNIQUE INDEX products_gtin_unique
            ON shopwired.products (gtin)
            WHERE gtin IS NOT NULL
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.products');
    }
};
