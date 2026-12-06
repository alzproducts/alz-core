<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('linnworks.stock_items', static function (Blueprint $table): void {
            $table->boolean('jit')->default(false)->after('minimum_level');
        });
    }

    public function down(): void
    {
        Schema::table('linnworks.stock_items', static function (Blueprint $table): void {
            $table->dropColumn('jit');
        });
    }
};
