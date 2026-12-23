<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string TABLE = 'catalog.product_images';

    /** Set when staff remove the image. Its record and masters stay. */
    private const string REMOVED_AT_COLUMN = 'removed_at';

    /** Why the image is still on the product after staff tried to remove it. */
    private const string REMOVAL_FAILURE_COLUMN = 'removal_failure_reason';

    /** True from the moment ShopWired gives an image its ID until a product sync lists that ID. */
    private const string AWAITS_SYNC_COLUMN = 'awaits_sync';

    private const string ALT_TEXT_COLUMN = 'alt_text';

    public function up(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->timestampTz(self::REMOVED_AT_COLUMN)->nullable();
            $table->text(self::REMOVAL_FAILURE_COLUMN)->nullable();
            $table->boolean(self::AWAITS_SYNC_COLUMN)->default(false);
            $table->text(self::ALT_TEXT_COLUMN)->nullable();
        });

        DB::statement(sprintf(
            <<<'SQL'
                UPDATE %1$s i
                SET %2$s = nullif(image ->> 'description', '')
                FROM catalog.products_view p
                CROSS JOIN LATERAL jsonb_array_elements(p.images) AS image
                WHERE p.external_id = i.product_external_id AND (image ->> 'id')::bigint = i.shopwired_image_id
                SQL,
            self::TABLE,
            self::ALT_TEXT_COLUMN,
        ));
    }

    public function down(): void
    {
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropColumn([self::REMOVED_AT_COLUMN, self::REMOVAL_FAILURE_COLUMN, self::AWAITS_SYNC_COLUMN, self::ALT_TEXT_COLUMN]);
        });
    }
};
