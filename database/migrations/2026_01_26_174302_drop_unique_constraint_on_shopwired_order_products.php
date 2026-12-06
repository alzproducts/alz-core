<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('shopwired.order_products', static function (Blueprint $table): void {
            $table->dropUnique(['order_external_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('shopwired.order_products', static function (Blueprint $table): void {
            $table->unique(['order_external_id', 'external_id']);
        });
    }
};
