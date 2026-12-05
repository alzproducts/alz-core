<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog.cost_price_changes', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->string('sku', 255);
            $table->string('supplier_id', 64);
            $table->string('supplier_name', 255);

            $table->decimal('old_cost_price', 12, 4);
            $table->decimal('new_cost_price', 12, 4);

            $table->timestampTz('changed_at')->useCurrent();

            $table->index(['sku', 'supplier_id']);
            $table->index('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.cost_price_changes');
    }
};
