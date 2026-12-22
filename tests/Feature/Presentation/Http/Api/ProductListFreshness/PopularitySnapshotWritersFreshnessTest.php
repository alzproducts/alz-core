<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\ProductListFreshness;

use App\Application\Catalog\UseCases\SnapshotProductPopularityRankingUseCase;
use App\Application\Catalog\UseCases\SnapshotSkuPopularityRankingUseCase;
use Closure;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

#[CoversNothing]
final class PopularitySnapshotWritersFreshnessTest extends ProductListFreshnessTestCase
{
    private const array SNAPSHOT_TABLES = ['catalog.product_popularity_snapshots', 'catalog.sku_popularity_snapshots'];

    private const string LEFTOVER_TITLE = 'Left by a killed run';

    private const int INSERT_CHUNK = 500;

    /** @var array<string, list<array<string, mixed>>>|null */
    private ?array $rowsFoundInSetUp = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->rowsFoundInSetUp = self::setTodaysRowsAside();

        $productId = $this->insertProduct(0);
        $this->insertVariation($productId, 0, 0);
        $this->insertProduct(1);
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->rowsFoundInSetUp !== null) {
            self::putTodaysRowsBack($this->rowsFoundInSetUp);
        }

        parent::tearDown();
    }

    #[Test]
    public function product_popularity_snapshot_is_listed_for_every_product_on_the_next_request(): void
    {
        [$before0, $fingerprint0] = $this->warm(0);
        [$before1, $fingerprint1] = $this->warm(1);
        self::assertNull($before0['popularity']);
        self::assertNull($before1['popularity']);

        $this->app->make(SnapshotProductPopularityRankingUseCase::class)->execute();

        $products = $this->listProducts();
        foreach ([0, 1] as $n) {
            $popularity = $products[self::productExternalId($n)]['popularity'] ?? null;
            self::assertIsArray($popularity, "Product {$n} must list today's popularity");
            self::assertIsInt($popularity['rank']);
        }
        self::assertNotSame($fingerprint0, $this->fragmentFingerprint(0));
        self::assertNotSame($fingerprint1, $this->fragmentFingerprint(1));
    }

    #[Test]
    public function sku_popularity_snapshot_is_listed_on_the_next_request(): void
    {
        [$before] = $this->warm(0);
        self::assertNull(self::listedVariation($before, 0)['popularity']);

        $this->app->make(SnapshotSkuPopularityRankingUseCase::class)->execute();

        $popularity = self::listedVariation($this->listedProduct(0), 0)['popularity'];
        self::assertIsArray($popularity);
        self::assertIsInt($popularity['rank']);
    }

    #[Test]
    public function passes_with_rows_already_present_for_today(): void
    {
        $this->leaveRowsOfAKilledRun();

        $this->betweenSetUpAndTearDown($this->product_popularity_snapshot_is_listed_for_every_product_on_the_next_request(...));
        $this->betweenSetUpAndTearDown($this->sku_popularity_snapshot_is_listed_on_the_next_request(...));
    }

    #[Test]
    public function leaves_existing_snapshot_rows_as_it_found_them(): void
    {
        $this->leaveRowsOfAKilledRun();
        $before = self::todaysRowsAsText();

        $this->betweenSetUpAndTearDown($this->writeBothSnapshots(...));

        self::assertSame($before, self::todaysRowsAsText());
    }

    #[Override]
    protected static function idBase(): int
    {
        return 2147480500;
    }

    #[Override]
    protected static function skuPrefix(): string
    {
        return 'FRESH-POP-';
    }

    /** @param Closure(): void $case */
    private function betweenSetUpAndTearDown(Closure $case): void
    {
        $rowsFoundInOuterSetUp = $this->rowsFoundInSetUp;

        try {
            $this->setUp();
            $case();
        } finally {
            $this->tearDown();
            parent::setUp();
            $this->rowsFoundInSetUp = $rowsFoundInOuterSetUp;
        }
    }

    private function writeBothSnapshots(): void
    {
        $this->app->make(SnapshotProductPopularityRankingUseCase::class)->execute();
        $this->app->make(SnapshotSkuPopularityRankingUseCase::class)->execute();
    }

    private function leaveRowsOfAKilledRun(): void
    {
        $this->writeBothSnapshots();

        foreach (self::SNAPSHOT_TABLES as $table) {
            $updated = DB::table($table)->whereRaw('snapshot_date = CURRENT_DATE')->update(['title' => self::LEFTOVER_TITLE]);
            self::assertGreaterThan(0, $updated, "{$table} must hold rows for today");
        }
    }

    /** @return array<string, list<array<string, mixed>>> today's rows, now deleted, keyed by table */
    private static function setTodaysRowsAside(): array
    {
        return DB::transaction(static function (): array {
            $rows = [];
            foreach (self::SNAPSHOT_TABLES as $table) {
                $rows[$table] = \array_values(\array_map(
                    static fn(object $row): array => \get_object_vars($row),
                    DB::select("DELETE FROM {$table} WHERE snapshot_date = CURRENT_DATE RETURNING *"),
                ));
            }

            return $rows;
        });
    }

    /** @param array<string, list<array<string, mixed>>> $rowsByTable */
    private static function putTodaysRowsBack(array $rowsByTable): void
    {
        DB::transaction(static function () use ($rowsByTable): void {
            foreach ($rowsByTable as $table => $rows) {
                DB::table($table)->whereRaw('snapshot_date = CURRENT_DATE')->delete();
                foreach (\array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
        });
    }

    /** @return array<string, list<mixed>> */
    private static function todaysRowsAsText(): array
    {
        $rows = [];
        foreach (self::SNAPSHOT_TABLES as $table) {
            $rows[$table] = \array_column(
                DB::select("SELECT s::text AS row_text FROM {$table} s WHERE snapshot_date = CURRENT_DATE ORDER BY 1"),
                'row_text',
            );
        }

        return $rows;
    }
}
