<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // intentional: no foreign key to linnworks.orders or order_items — a refund can name an order the order sync has
        // not stored, and order lines cascade-delete with their order, which would silently drop refunds.
        Schema::create('linnworks.order_refunds', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('linnworks_refund_row_id')->unique();
            $table->integer('linnworks_refund_header_id')->index();
            $table->uuid('linnworks_order_id')->index();
            $table->uuid('order_item_row_id')->nullable()->index();
            $table->uuid('order_item_return_id')->nullable()->index();
            $table->decimal('amount', 18, 4);
            $table->timestampTz('create_date')->index();
            $table->timestampTz('action_date')->nullable()->index();
            $table->integer('refund_status');
            $table->integer('cancellation_quantity');
            $table->boolean('is_shipping_refund');
            $table->boolean('is_additional_refund');
            $table->boolean('is_actioned');
            $table->boolean('is_header_actioned');
            $table->timestampsTz();
        });

        Schema::create('linnworks.order_returns', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->integer('linnworks_return_id')->unique();
            $table->uuid('linnworks_order_id')->index();
            $table->uuid('order_item_row_id')->nullable()->index();
            $table->integer('return_quantity');
            $table->boolean('is_scrapped');
            $table->integer('scrap_quantity');
            $table->integer('exchange_quantity');
            $table->uuid('exchange_linnworks_order_id')->nullable();
            $table->uuid('linnworks_refund_row_id')->nullable()->index();
            $table->boolean('is_actioned');
            $table->timestampTz('actioned_date')->nullable()->index();
            $table->timestampTz('return_date')->index();
            $table->timestampTz('last_date')->nullable();
            $table->boolean('is_logically_deleted');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('linnworks.order_returns');
        Schema::dropIfExists('linnworks.order_refunds');
    }
};
