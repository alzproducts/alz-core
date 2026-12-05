<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Repositories;

use App\Infrastructure\Catalog\Repositories\CreditTierDriftSql;
use App\Infrastructure\Shopwired\Clients\Traits\MergesCustomFieldsTrait;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(CreditTierDriftSql::class)]
final class CreditTierDriftSqlTest extends TestCase
{
    private const int CLEARED = 2147482900;

    private const int STILL_LABELLED = 2147482901;

    private const string FIXED_TIME = '2026-10-01 09:30:00+00';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        DB::setDefaultConnection('pgsql');
        // intentional: no DB trait — under --parallel it swaps to a per-worker database; a plain transaction keeps the fixtures private
        DB::beginTransaction();
    }

    #[Override]
    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    #[Test]
    public function a_label_cleared_through_the_custom_field_merge_is_no_longer_drift_for_a_product_with_no_tier(): void
    {
        $this->product(self::CLEARED, self::mergeCustomFields(['custom_label_0' => 'A'], ['custom_label_0' => null]));
        $this->product(self::STILL_LABELLED, ['custom_label_0' => 'A']);
        $this->creditSnapshot(self::CLEARED);
        $this->creditSnapshot(self::STILL_LABELLED);

        $drift = DB::select(
            'SELECT external_id, target_label FROM (' . CreditTierDriftSql::SQL . ') AS drift WHERE external_id IN (?, ?) ORDER BY external_id',
            [self::CLEARED, self::STILL_LABELLED],
        );

        self::assertSame(
            [['external_id' => self::STILL_LABELLED, 'target_label' => null]],
            \array_map(static fn(object $row): array => (array) $row, $drift),
        );
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, string|null> $newFields
     *
     * @return array<string, mixed>
     */
    private static function mergeCustomFields(array $existing, array $newFields): array
    {
        $merger = new class {
            use MergesCustomFieldsTrait {
                mergeCustomFields as public;
            }
        };

        return $merger::mergeCustomFields($existing, $newFields);
    }

    /**
     * @param array<string, mixed> $customFields
     */
    private function product(int $externalId, array $customFields): void
    {
        DB::table('shopwired.products')->insert([
            'id' => \sprintf('%08x-0000-4000-8000-%012x', $externalId, 0),
            'external_id' => $externalId,
            'sku' => "CTD-{$externalId}",
            'title' => "Credit tier drift {$externalId}",
            'description' => '<p>Credit tier drift</p>',
            'slug' => "ctd-{$externalId}",
            'url' => "/ctd-{$externalId}",
            'price' => '10.00',
            'stock' => 5,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => '[]',
            'images' => '[]',
            'custom_fields' => \json_encode($customFields, \JSON_THROW_ON_ERROR),
            'filters' => '{}',
            'shopwired_created_at' => self::FIXED_TIME,
            'shopwired_updated_at' => self::FIXED_TIME,
            'created_at' => self::FIXED_TIME,
            'updated_at' => self::FIXED_TIME,
        ]);
    }

    private function creditSnapshot(int $externalId): void
    {
        DB::table('catalog.credit_product_popularity_snapshots')->insert([
            'snapshot_date' => '2099-12-31',
            'algorithm_version' => 1,
            'parent_external_id' => $externalId,
            'calculated_sort_order' => 1,
            'main_qty' => 0,
            'main_turnover' => 0,
            'recent_qty' => 0,
            'recent_turnover' => 0,
            'main_qty_rank' => 0,
            'main_turnover_rank' => 0,
            'recent_qty_rank' => 0,
            'recent_turnover_rank' => 0,
            'main_score' => 0,
            'recent_score' => 0,
            'final_score' => 1,
            'trend' => 0,
            'credit_tier' => null,
        ]);
    }
}
