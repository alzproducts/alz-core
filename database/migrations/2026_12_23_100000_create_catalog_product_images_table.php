<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Written together when the shop copy is made, so either all are set or none is. */
    private const array SHOP_COPY_COLUMNS = [
        'shop_copy_key',
        'shop_copy_width',
        'shop_copy_height',
        'shop_copy_file_size',
        'shop_copy_settings_version',
    ];

    public function up(): void
    {
        Schema::create('catalog.product_images', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            // intentional: no foreign key to shopwired.products — the record outlives a deleted product.
            $table->integer('product_external_id');
            // intentional: the ShopWired columns are null until ShopWired holds the image, and change when it is replaced.
            $table->bigInteger('shopwired_image_id')->nullable();
            $table->text('shopwired_url')->nullable();
            $table->integer('position')->nullable();
            $table->text('shop_copy_key')->nullable()->unique();
            $table->integer('shop_copy_width')->nullable();
            $table->integer('shop_copy_height')->nullable();
            $table->integer('shop_copy_file_size')->nullable();
            $table->integer('shop_copy_settings_version')->nullable();
            $table->timestampTz('last_associated_at')->nullable();
            $table->timestampTz('pending_cleanup_at')->nullable();
            $table->timestampsTz();
            $table->unique(['product_external_id', 'shopwired_image_id'], 'product_images_product_shopwired_image_unique');
        });

        DB::statement(sprintf(
            'ALTER TABLE catalog.product_images ADD CONSTRAINT chk_product_images_shop_copy_complete CHECK (num_nonnulls(%s) IN (0, %d))',
            implode(', ', self::SHOP_COPY_COLUMNS),
            count(self::SHOP_COPY_COLUMNS),
        ));

        // intentional: the catalog default privileges grant authenticated access; only alz-core reads and writes image records.
        DB::statement('REVOKE ALL ON catalog.product_images FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.product_images');
    }
};
