<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('UPDATE shopwired.orders SET shipping_cost = 0 WHERE shipping_cost IS NULL');

        Schema::table('shopwired.orders', static function (Blueprint $table): void {
            $table->decimal('shipping_cost', 14, 6)->default(0)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('shopwired.orders', static function (Blueprint $table): void {
            $table->decimal('shipping_cost', 14, 6)->nullable()->default(null)->change();
        });
    }
};
