<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Saved together just before the first delete call, so a removal has either both or neither. */
    private const array STARTED_COLUMNS = ['shopwired_image_ids', 'variation_image_ids'];

    public function up(): void
    {
        Schema::create('catalog.product_image_removals', static function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('product_image_id')->unique()->constrained('catalog.product_images')->cascadeOnDelete();
            foreach (self::STARTED_COLUMNS as $column) {
                $table->jsonb($column)->nullable();
            }
            $table->timestampsTz();
        });

        DB::statement(sprintf(
            'ALTER TABLE catalog.product_image_removals ADD CONSTRAINT chk_product_image_removals_started_complete CHECK (num_nonnulls(%s) IN (0, %d))',
            implode(', ', self::STARTED_COLUMNS),
            count(self::STARTED_COLUMNS),
        ));

        DB::statement(<<<'SQL'
            COMMENT ON TABLE catalog.product_image_removals IS
            'One row per removed image that ShopWired may still hold, deleted when it is gone from there. A retry continues from it.'
            SQL);

        // intentional: the catalog default privileges grant authenticated access; only alz-core reads and writes removals.
        DB::statement('REVOKE ALL ON catalog.product_image_removals FROM authenticated, anon');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.product_image_removals');
    }
};
