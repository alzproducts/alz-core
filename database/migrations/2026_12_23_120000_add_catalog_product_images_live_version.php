<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string TABLE = 'catalog.product_images';

    /** The master version and output settings version of the shop copy that ShopWired now shows. */
    private const array LIVE_VERSION_COLUMNS = ['live_master_version', 'live_settings_version'];

    /** Set while ShopWired's last answer for the image was a refusal. */
    private const string FAILURE_COLUMN = 'upload_failure_reason';

    public function up(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            foreach (self::LIVE_VERSION_COLUMNS as $column) {
                $table->integer($column)->nullable();
            }
            $table->text(self::FAILURE_COLUMN)->nullable();
        });

        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT chk_product_images_live_version_complete CHECK (num_nonnulls(%s) IN (0, %d))',
            self::TABLE,
            implode(', ', self::LIVE_VERSION_COLUMNS),
            count(self::LIVE_VERSION_COLUMNS),
        ));
    }

    public function down(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropColumn([...self::LIVE_VERSION_COLUMNS, self::FAILURE_COLUMN]);
        });
    }
};
