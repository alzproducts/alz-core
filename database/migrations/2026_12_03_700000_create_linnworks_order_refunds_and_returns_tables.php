<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const array TABLES = ['linnworks.order_refunds', 'linnworks.order_refund_headers', 'linnworks.order_returns'];

    public function up(): void
    {
        // intentional: no foreign keys, between these tables or to linnworks.orders and order_items — a refund can name
        // a header or order the sync has not stored, and order lines cascade-delete with their order.
        Schema::create('linnworks.order_refunds', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('pk_refund_row_id')->unique();
            $table->uuid('fk_order_id')->index();
            $table->string('reason', 255)->nullable();
            $table->decimal('amount', 16, 6)->nullable();
            $table->uuid('fk_bank_id');
            $table->uuid('fk_order_item_id')->nullable()->index();
            $table->boolean('actioned');
            $table->boolean('accounting_exported');
            $table->timestamp('create_date', 6)->index();
            $table->string('refund_reference', 255)->nullable();
            $table->integer('cancellation_quantity')->nullable();
            $table->uuid('fk_order_item_return_id')->nullable()->index();
            $table->timestamp('action_date', 6)->nullable()->index();
            $table->string('refund_status', 32)->nullable();
            $table->string('channel_reason', 64)->nullable();
            $table->string('channel_reason_sec', 64)->nullable();
            $table->integer('retry_count');
            $table->boolean('is_shipping_refund')->nullable();
            $table->boolean('is_additional_refund')->nullable();
            $table->boolean('is_channel_initiated');
            $table->string('sub_status_tag', 32)->nullable();
            $table->integer('fk_refund_header_id')->nullable()->index();
            $table->smallInteger('refunded_unit');
            $table->boolean('internal')->nullable();
            $table->boolean('ignored_validation')->nullable();
            $table->string('reason_category', 64)->nullable();
            $table->string('insufficient_refund_tag', 64)->nullable();
            $table->string('insufficient_refund_note', 255)->nullable();
            $table->boolean('header_actioned')->nullable();
            $table->timestampsTz();
        });

        Schema::create('linnworks.order_refund_headers', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->integer('pk_refund_header_id')->unique();
            $table->uuid('fk_order_id')->index();
            $table->timestamp('created_date', 6)->index();
            $table->timestamp('last_actioned_date', 6)->nullable()->index();
            $table->integer('num_order_id');
            $table->string('order_source', 50);
            $table->string('order_sub_source', 50);
            $table->smallInteger('status');
            $table->string('sub_status', 255)->nullable();
            $table->string('external_reference', 64)->nullable();
            $table->boolean('actioned');
            $table->decimal('amount', 16, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->boolean('channel_initiated')->nullable();
            $table->timestampsTz();
        });

        Schema::create('linnworks.order_returns', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->integer('pk_return_id')->unique();
            $table->string('row_type', 32);
            $table->string('return_reference', 32);
            $table->uuid('fk_order_id')->index();
            $table->uuid('fk_order_item_row_id')->nullable()->index();
            $table->string('channel_reason', 64)->nullable();
            $table->string('channel_reason_sec', 64)->nullable();
            $table->string('reason', 255);
            $table->string('category', 50);
            $table->integer('return_qty');
            $table->uuid('fk_return_location_id')->nullable();
            $table->boolean('scrapped');
            $table->integer('scrap_qty')->nullable();
            $table->timestamp('last_date', 6)->index();
            $table->uuid('fk_new_order_id')->nullable();
            $table->uuid('fk_new_order_item_row_id')->nullable();
            $table->uuid('fk_new_stock_item_id')->nullable();
            $table->integer('new_qty')->nullable();
            $table->double('pending_refund_amount')->nullable();
            $table->double('additional_cost')->nullable();
            $table->uuid('fk_refund_row_id')->nullable()->index();
            $table->timestamp('return_date', 6)->index();
            $table->boolean('b_logical_delete');
            $table->integer('fk_order_item_batch_id')->nullable();
            $table->integer('rma_header_id');
            $table->smallInteger('status_header');
            $table->string('status_tag', 255)->nullable();
            $table->boolean('actioned');
            $table->timestamp('actioned_date', 6)->nullable();
            $table->uuid('despatch_location_id')->nullable();
            $table->integer('batch_inventory_id')->nullable();
            $table->string('last_state', 16)->nullable();
            $table->string('binrack_override', 64)->nullable();
            $table->timestampsTz();
        });

        // intentional: the linnworks default privileges grant DML to authenticated; only the sync writes these tables,
        // and agent_readonly reads them through its own column grants.
        DB::statement('REVOKE ALL ON ' . implode(', ', self::TABLES) . ' FROM authenticated, anon');
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
