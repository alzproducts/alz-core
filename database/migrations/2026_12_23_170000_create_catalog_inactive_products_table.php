<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog.inactive_products', static function (Blueprint $table): void {
            // intentional: no foreign key to shopwired.products — the row outlives a deleted product.
            $table->integer('product_external_id')->primary();
            $table->timestampTz('inactive_since');
        });

        DB::statement(<<<'SQL'
            COMMENT ON TABLE catalog.inactive_products IS
            'One row per ShopWired product that is inactive or deleted, with the date it became so. The product sync removes the row when the product is active again.'
            SQL);

        // intentional: the catalog default privileges grant authenticated access; only alz-core reads and writes these dates.
        DB::statement('REVOKE ALL ON catalog.inactive_products FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.inactive_products');
    }
};
