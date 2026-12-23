<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Smallest longest side, in pixels, of each quality tier. */
    private const int GOOD_MIN_LONGEST_SIDE = 2048;

    private const int ACCEPTABLE_MIN_LONGEST_SIDE = 1000;

    private const array FORMATS = ['jpeg', 'png'];

    /** Copied from ShopWired, or uploaded by staff. */
    private const array SOURCES = ['imported', 'uploaded'];

    public function up(): void
    {
        Schema::create('catalog.product_image_masters', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            // intentional: no cascade — deleting an image must not lose the keys of master files still in storage.
            $table->foreignUuid('product_image_id')->constrained('catalog.product_images');
            $table->integer('version');
            $table->text('storage_key')->unique();
            $table->integer('width');
            $table->integer('height');
            $table->integer('file_size');
            $table->string('format', 16);
            $table->string('source', 16);
            $table->string('quality_tier', 16)->storedAs(sprintf(
                "CASE WHEN greatest(width, height) >= %d THEN 'good' WHEN greatest(width, height) >= %d THEN 'acceptable' ELSE 'poor' END",
                self::GOOD_MIN_LONGEST_SIDE,
                self::ACCEPTABLE_MIN_LONGEST_SIDE,
            ));
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['product_image_id', 'version']);
        });

        DB::statement(sprintf(
            "ALTER TABLE catalog.product_image_masters
                ADD CONSTRAINT chk_product_image_masters_positive CHECK (least(version, width, height, file_size) > 0),
                ADD CONSTRAINT chk_product_image_masters_format CHECK (format IN ('%s')),
                ADD CONSTRAINT chk_product_image_masters_source CHECK (source IN ('%s'))",
            implode("', '", self::FORMATS),
            implode("', '", self::SOURCES),
        ));

        DB::statement(<<<'SQL'
            COMMENT ON TABLE catalog.product_image_masters IS
            'One row per master version of a product image. The highest version is the current master, and its quality_tier is the image''s.'
            SQL);

        // intentional: the catalog default privileges grant authenticated access; only alz-core reads and writes masters.
        DB::statement('REVOKE ALL ON catalog.product_image_masters FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.product_image_masters');
    }
};
