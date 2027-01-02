<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.deleted_orders', static function (Blueprint $table): void {
            $table->bigInteger('external_id')->primary();
            $table->timestampTz('deleted_at')->useCurrent();
        });

        DB::statement(<<<'SQL'
            COMMENT ON TABLE shopwired.deleted_orders IS
            'ShopWired IDs of orders deleted in ShopWired. Every order save skips them, so that a sync that fetched an '
            'order before its deletion cannot put it back.'
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.deleted_orders');
    }
};
