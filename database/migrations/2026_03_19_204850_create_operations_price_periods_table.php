<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('operations.price_periods', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));

            $table->string('sku', 255);

            $table->decimal('base_price_gross', 14, 6);
            $table->decimal('sale_price_gross', 14, 6)->nullable();
            $table->decimal('effective_price_gross', 14, 6);

            $table->boolean('price_has_tax');

            $table->timestampTz('effective_from');
            $table->timestampTz('effective_to')->nullable();

            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement('
            CREATE UNIQUE INDEX idx_price_periods_current_sku
            ON operations.price_periods (sku)
            WHERE effective_to IS NULL
        ');

        DB::statement('
            CREATE INDEX idx_price_periods_sku_effective_from
            ON operations.price_periods (sku, effective_from)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('operations.price_periods');
    }
};
