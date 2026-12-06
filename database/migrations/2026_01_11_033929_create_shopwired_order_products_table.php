<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.order_products', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->uuid('order_id');
            $table->foreign('order_id')
                ->references('id')
                ->on('shopwired.orders')
                ->cascadeOnDelete();

            $table->integer('order_external_id');
            $table->integer('external_id');

            $table->unique(['order_external_id', 'external_id']);

            $table->string('title', 255);
            $table->string('sku', 100);

            $table->decimal('price', 14, 6);
            $table->decimal('price_vat', 14, 6);
            $table->decimal('total', 14, 6);
            $table->decimal('total_vat', 14, 6);
            $table->decimal('original_price', 14, 6);
            $table->decimal('cost_price', 14, 6)->nullable();

            $table->integer('quantity');
            $table->decimal('vat_rate', 5, 1);

            $table->text('comments')->nullable();
            $table->jsonb('variation')->nullable();
            $table->jsonb('custom_fields')->nullable();

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('order_id');
            $table->index('sku');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.order_products');
    }
};
