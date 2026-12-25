<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const int FIRST_ATTEMPT = 1;

    private const int NO_REFUSALS = 0;

    public function up(): void
    {
        Schema::table('shopwired.unconfirmed_stock_pushes', static function (Blueprint $table): void {
            $table->integer('attempts')->default(self::FIRST_ATTEMPT);
            $table->integer('refusals')->default(self::NO_REFUSALS);
        });

        DB::statement(<<<'SQL'
            COMMENT ON COLUMN shopwired.unconfirmed_stock_pushes.attempts IS
            'Pushes of this SKU since ShopWired last confirmed one.'
            SQL);
        DB::statement(<<<'SQL'
            COMMENT ON COLUMN shopwired.unconfirmed_stock_pushes.refusals IS
            'How many of those pushes failed and were certainly not stored. The stock syncs drop the row after too many, but only when that is true of every attempt.'
            SQL);
    }

    public function down(): void
    {
        Schema::table('shopwired.unconfirmed_stock_pushes', static function (Blueprint $table): void {
            $table->dropColumn(['attempts', 'refusals']);
        });
    }
};
