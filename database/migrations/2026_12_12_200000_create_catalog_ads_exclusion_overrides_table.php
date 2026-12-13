<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual overrides for the monthly Ads Exclude label (custom_label_3). An entry names a SKU, and the label job resolves it
 * to its ShopWired parent product on every run, so it holds for the whole product and needs no product id at seed time.
 * never_exclude beats force_exclude, and both beat the rule.
 */
return new class extends Migration {
    /**
     * Products approved for exclusion that the rule cannot tag, because each has a small account sale in the window:
     * the Decades Reminiscence Book, the Jelly Switch and the Percy B&W cat. The rule tags the other approved item IDs
     * itself, so they need no override.
     */
    private const array FORCE_EXCLUDE_SKUS = ['LI-DECBOOK', '1005210', '1005755'];

    public function up(): void
    {
        Schema::create('catalog.ads_exclusion_overrides', static function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 100)->unique();
            $table->string('mode', 16);
            $table->text('reason');
            $table->string('added_by', 100);
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE catalog.ads_exclusion_overrides
                ADD CONSTRAINT chk_ads_exclusion_overrides_mode CHECK (mode IN ('never_exclude', 'force_exclude'))
            SQL);

        // intentional: the catalog default privileges grant authenticated SELECT; overrides are staff-only.
        DB::statement('REVOKE ALL ON catalog.ads_exclusion_overrides FROM authenticated, anon');

        DB::table('catalog.ads_exclusion_overrides')->insert([
            'sku' => '1005585',
            'mode' => 'never_exclude',
            'reason' => 'Kick Plates: credit customers view it even when they do not buy, and it is possibly a common Custom Product base (10/12/2026)',
            'added_by' => 'Tom',
        ]);

        DB::table('catalog.ads_exclusion_overrides')->insert(array_map(
            static fn(string $sku): array => [
                'sku' => $sku,
                'mode' => 'force_exclude',
                'reason' => 'Approved PMax exclusion the rule cannot tag: it has account sales (13/12/2026)',
                'added_by' => 'Tom',
            ],
            self::FORCE_EXCLUDE_SKUS,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.ads_exclusion_overrides');
    }
};
