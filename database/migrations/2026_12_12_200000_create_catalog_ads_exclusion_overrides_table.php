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
     * Tom approved these item IDs for exclusion on 10/12/2026. LMX-407.1E is left out: it is a variation of the Lifemax
     * Talking Atomic Watch, whose LMX-407.3E he kept, and the label covers the whole product. DO-100W is left out too.
     */
    private const array FORCE_EXCLUDE_SKUS = [
        '1005385', '1005744', 'LI-DECBOOK', '100380', '1005737', 'TT-S8', '1005274', '1005275',
        '100364', '1005654', '100466', '1005210', '100508', 'SOL-C500', '100164', '100158',
    ];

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
            'reason' => 'Kick Plates: credit customers view it even when they do not buy, and it is possibly a common Custom Product base (Tom, 10/12/2026)',
            'added_by' => 'Tom',
        ]);

        DB::table('catalog.ads_exclusion_overrides')->insert(\array_map(
            static fn(string $sku): array => [
                'sku' => $sku,
                'mode' => 'force_exclude',
                'reason' => 'PMax item-ID exclusion approved by Tom on 10/12/2026',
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
