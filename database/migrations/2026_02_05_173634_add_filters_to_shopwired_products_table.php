<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('shopwired.products', static function (Blueprint $table): void {
            $table->jsonb('filters')->default('{}');
        });

        DB::statement('CREATE INDEX products_filters_gin_idx ON shopwired.products USING GIN (filters)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS shopwired.products_filters_gin_idx');

        Schema::table('shopwired.products', static function (Blueprint $table): void {
            $table->dropColumn('filters');
        });
    }
};
