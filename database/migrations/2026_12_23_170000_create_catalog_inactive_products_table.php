<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** The real date of a product that is already inactive or deleted is unknown, so its two years start now. */
    private const string SEEDED_INACTIVE_SINCE = 'now()';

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

        DB::statement(sprintf(
            <<<'SQL'
                INSERT INTO catalog.inactive_products (product_external_id, inactive_since)
                SELECT external_id, %1$s FROM catalog.products_view WHERE NOT is_active
                UNION
                SELECT i.product_external_id, %1$s
                FROM catalog.product_images i
                WHERE NOT EXISTS (SELECT 1 FROM catalog.products_view p WHERE p.external_id = i.product_external_id)
                SQL,
            self::SEEDED_INACTIVE_SINCE,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.inactive_products');
    }
};
