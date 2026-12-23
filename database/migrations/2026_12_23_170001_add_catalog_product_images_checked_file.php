<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string TABLE = 'catalog.product_images';

    /** ShopWired's file at the last health check: which image it was, and its size in bytes. */
    private const string CHECKED_IMAGE_COLUMN = 'checked_shopwired_image_id';

    private const string CHECKED_SIZE_COLUMN = 'checked_file_size';

    public function up(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->bigInteger(self::CHECKED_IMAGE_COLUMN)->nullable();
            $table->integer(self::CHECKED_SIZE_COLUMN)->nullable();
        });

        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT chk_product_images_checked_file_complete CHECK (num_nonnulls(%s, %s) IN (0, 2))',
            self::TABLE,
            self::CHECKED_IMAGE_COLUMN,
            self::CHECKED_SIZE_COLUMN,
        ));
    }

    public function down(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropColumn([self::CHECKED_IMAGE_COLUMN, self::CHECKED_SIZE_COLUMN]);
        });
    }
};
