<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string TABLE = 'catalog.product_images';

    private const string MADE_AT_COLUMN = 'shop_copy_made_at';

    private const string COMPLETE_CHECK = 'chk_product_images_shop_copy_complete';

    private const array EARLIER_SHOP_COPY_COLUMNS = [
        'shop_copy_key',
        'shop_copy_width',
        'shop_copy_height',
        'shop_copy_file_size',
        'shop_copy_settings_version',
        'shop_copy_master_version',
    ];

    /** Written together when the shop copy is made, so either all are set or none is. */
    private const array SHOP_COPY_COLUMNS = [...self::EARLIER_SHOP_COPY_COLUMNS, self::MADE_AT_COLUMN];

    public function up(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->timestampTz(self::MADE_AT_COLUMN)->nullable();
        });

        self::replaceCompleteCheck(self::SHOP_COPY_COLUMNS);
    }

    public function down(): void
    {
        self::replaceCompleteCheck(self::EARLIER_SHOP_COPY_COLUMNS);

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropColumn(self::MADE_AT_COLUMN);
        });
    }

    /**
     * @param list<string> $columns
     */
    private static function replaceCompleteCheck(array $columns): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %1$s DROP CONSTRAINT %2$s, ADD CONSTRAINT %2$s CHECK (num_nonnulls(%3$s) IN (0, %4$d))',
            self::TABLE,
            self::COMPLETE_CHECK,
            implode(', ', $columns),
            count($columns),
        ));
    }
};
