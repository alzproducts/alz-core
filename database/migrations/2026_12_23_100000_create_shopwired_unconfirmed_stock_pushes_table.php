<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shopwired.unconfirmed_stock_pushes', static function (Blueprint $table): void {
            $table->text('sku')->primary();
            $table->timestampTz('unconfirmed_since')->useCurrent();
        });

        DB::statement(<<<'SQL'
            COMMENT ON TABLE shopwired.unconfirmed_stock_pushes IS
            'SKUs whose stock was pushed to ShopWired with no confirmation yet, so ShopWired may hold a number the local '
            'stock columns do not show. The stock syncs push these SKUs again until ShopWired confirms them.'
            SQL);

        // intentional: the shopwired default privileges grant DML to authenticated; only the stock syncs write this table.
        DB::statement('REVOKE ALL ON shopwired.unconfirmed_stock_pushes FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists('shopwired.unconfirmed_stock_pushes');
    }
};
