<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.order_admin_comments', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->uuid('order_id');
            $table->foreign('order_id')
                ->references('id')
                ->on('shopwired.orders')
                ->cascadeOnDelete();

            $table->integer('order_external_id');
            $table->integer('external_id')->nullable();

            $table->text('content');
            $table->integer('status_id')->nullable();

            $table->timestampTz('created_at_shopwired')->nullable();

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('order_id');
            $table->index('order_external_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.order_admin_comments');
    }
};
