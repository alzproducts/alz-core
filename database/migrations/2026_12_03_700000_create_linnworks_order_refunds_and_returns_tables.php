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
            // intentional: text, not uuid — the Linnworks type of pkRefundRowId and pkRefundHeaderId is unverified.
            $table->string('linnworks_refund_row_id', 64)->unique();
            $table->string('linnworks_refund_header_id', 64)->index();
            $table->uuid('linnworks_order_id')->index();
            $table->uuid('order_item_row_id')->nullable()->index();
            $table->decimal('amount', 18, 4);
            $table->timestampTz('action_date')->index();
            $table->integer('refund_status');
            $table->integer('cancellation_quantity');
            $table->boolean('is_shipping_refund');
            $table->boolean('is_additional_refund');
            $table->timestampsTz();
        });

        Schema::create('linnworks.order_returns', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->bigInteger('linnworks_return_id')->unique();
            $table->uuid('linnworks_order_id')->index();
            $table->uuid('order_item_row_id')->nullable()->index();
            $table->integer('return_quantity');
            $table->boolean('is_scrapped');
            $table->integer('scrap_quantity');
            $table->integer('exchange_quantity');
            $table->uuid('exchange_linnworks_order_id')->nullable();
            $table->string('linnworks_refund_row_id', 64)->nullable()->index();
            $table->timestampTz('actioned_date')->index();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('linnworks.order_returns');
        Schema::dropIfExists('linnworks.order_refunds');
    }
};
