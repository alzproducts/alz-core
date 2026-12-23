<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog.product_image_uploads', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('product_image_id')->unique()->constrained('catalog.product_images')->cascadeOnDelete();
            $table->integer('master_version');
            $table->integer('settings_version');
            $table->integer('width');
            $table->integer('height');
            $table->jsonb('known_shopwired_image_ids');
            $table->timestampTz('attempted_at');
            // intentional: null until ShopWired's ID for the new image is saved on the image record.
            $table->bigInteger('shopwired_image_id')->nullable();
            $table->bigInteger('replaced_shopwired_image_id')->nullable();
            $table->jsonb('image_layout')->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            COMMENT ON TABLE catalog.product_image_uploads IS
            'One row per image on its way to ShopWired, deleted when it is live. A retry continues from it.'
            SQL);

        // intentional: the catalog default privileges grant authenticated access; only alz-core reads and writes uploads.
        DB::statement('REVOKE ALL ON catalog.product_image_uploads FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.product_image_uploads');
    }
};
