<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog.retired_product_images', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->integer('product_external_id');
            $table->bigInteger('shopwired_image_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['product_external_id', 'shopwired_image_id'], 'retired_product_images_product_image_unique');
        });

        DB::statement(<<<'SQL'
            COMMENT ON TABLE catalog.retired_product_images IS
            'ShopWired image IDs that alz-core replaced or removed. ShopWired can list a deleted image for a while, so the product sync ignores these.'
            SQL);

        // intentional: the catalog default privileges grant authenticated access; only alz-core reads and writes retired IDs.
        DB::statement('REVOKE ALL ON catalog.retired_product_images FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.retired_product_images');
    }
};
