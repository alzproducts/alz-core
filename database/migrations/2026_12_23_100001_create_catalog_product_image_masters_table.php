<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Quality tier => its smallest longest side in pixels, best tier first. */
    private const array TIER_MIN_LONGEST_SIDES = ['good' => 2048, 'acceptable' => 1000];

    /** The tier of a master below every minimum. */
    private const string LOWEST_TIER = 'poor';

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
            $table->string('quality_tier', 16)->storedAs(self::qualityTierSql());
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

    private static function qualityTierSql(): string
    {
        $sql = 'CASE';
        foreach (self::TIER_MIN_LONGEST_SIDES as $tier => $minimum) {
            $sql .= sprintf(" WHEN greatest(width, height) >= %d THEN '%s'", $minimum, $tier);
        }

        return $sql . sprintf(" ELSE '%s' END", self::LOWEST_TIER);
    }
};
