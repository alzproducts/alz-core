<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\TestCase;

/**
 * The ranged walk's secondary-reference exclusion probes shopwired.orders by external_id::text once per sale,
 * so it must reach the expression index rather than scan the table.
 */
#[CoversNothing]
final class ShopwiredLinnworksRelatedOrdersBetweenPlanTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRelatedLinnworksOrders;

    private const string FROM = '2026-10-01 00:00:00+01';

    private const string BEFORE = '2026-11-01 00:00:00+00';

    private const string TEXT_INDEX = 'idx_shopwired_orders_external_id_text';

    private const int BULK_ORDERS = 2_000;

    private const int SALES = 25;

    private int $nextNumOrderId = 970_000_000;

    #[Test]
    public function the_matched_cte_reaches_shopwired_orders_without_a_sequential_scan(): void
    {
        $this->seedOrdersOutsideRange();
        foreach (\range(1, self::SALES) as $sale) {
            $this->shopwiredOrder(1_700_100_000 + $sale, 7_100_000 + $sale, placedAt: '2026-10-15 10:00:00+00');
            $this->linnworksOrder("CHANNEL-{$sale}", 'A' . (7_100_000 + $sale));
        }
        DB::statement('ANALYZE shopwired.orders');
        DB::statement('ANALYZE linnworks.orders');

        $matched = $this->subplan($this->explainBody(), 'CTE matched');

        self::assertNotNull($matched, 'the plan has no materialised matched CTE');
        self::assertSame([], \array_values(\array_filter(
            $this->nodes($matched),
            static fn(array $node): bool => $node['Node Type'] === 'Seq Scan'
                && ($node['Schema'] ?? null) === 'shopwired'
                && ($node['Relation Name'] ?? null) === 'orders',
        )), 'the matched CTE sequentially scans shopwired.orders');
        self::assertContains(self::TEXT_INDEX, \array_column($this->nodes($matched), 'Index Name'));
    }

    #[Test]
    public function a_linnworks_order_with_a_non_numeric_secondary_reference_matches_by_reference_with_or_without_the_index(): void
    {
        $this->shopwiredOrder(1_700_200_001, 7_200_001, placedAt: '2026-10-15 10:00:00+00');
        $order = $this->linnworksOrder('AMZ-026-1234567-0001', 'A7200001');
        $sql = 'SELECT shopwired_order_external_id, linnworks_order_id, link_type, depth, parent_linnworks_order_id
                FROM catalog.shopwired_linnworks_related_orders_between(?, ?) WHERE shopwired_order_external_id = 1700200001';

        $withIndex = $this->rows($sql);
        DB::statement('SET LOCAL enable_indexscan = off');
        DB::statement('SET LOCAL enable_bitmapscan = off');
        DB::statement('SET LOCAL enable_indexonlyscan = off');
        $withoutIndex = $this->rows($sql);

        self::assertSame([[
            'shopwired_order_external_id' => 1_700_200_001,
            'linnworks_order_id' => $order,
            'link_type' => 'direct',
            'depth' => 0,
            'parent_linnworks_order_id' => null,
        ]], $withIndex);
        self::assertSame($withoutIndex, $withIndex);
    }

    /** Clones one order placed long before the range, so the table is large but holds few sales in range. */
    private function seedOrdersOutsideRange(): void
    {
        $this->shopwiredOrder(1_700_000_000, 7_000_000, placedAt: '2024-01-15 10:00:00+00');
        DB::statement(
            "INSERT INTO shopwired.orders
             SELECT (jsonb_populate_record(o, jsonb_build_object(
                 'id', gen_random_uuid(), 'external_id', 1700000000 + g, 'reference', 7000000 + g
             ))).*
             FROM shopwired.orders o, generate_series(1, ?) g
             WHERE o.external_id = 1700000000",
            [self::BULK_ORDERS],
        );
    }

    /**
     * EXPLAINs the function's own body, so the plan is the deployed SQL's rather than a copy's.
     *
     * @return array<string, mixed>
     */
    private function explainBody(): array
    {
        $body = DB::selectOne(
            "SELECT prosrc FROM pg_proc
             WHERE oid = 'catalog.shopwired_linnworks_related_orders_between(timestamptz, timestamptz)'::regprocedure",
        )->prosrc;
        $body = (string) \preg_replace(
            ['/\bplaced_from\b/', '/\bplaced_before\b/'],
            ["'" . self::FROM . "'::timestamptz", "'" . self::BEFORE . "'::timestamptz"],
            $body,
        );

        $plan = DB::selectOne('EXPLAIN (ANALYZE, VERBOSE, FORMAT JSON) ' . $body)->{'QUERY PLAN'};

        return \json_decode($plan, true, flags: \JSON_THROW_ON_ERROR)[0]['Plan'];
    }

    /**
     * @param array<string, mixed> $plan
     *
     * @return array<string, mixed>|null
     */
    private function subplan(array $plan, string $name): ?array
    {
        foreach ($this->nodes($plan) as $node) {
            if (($node['Subplan Name'] ?? null) === $name) {
                return $node;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $plan
     *
     * @return list<array<string, mixed>>
     */
    private function nodes(array $plan): array
    {
        $nodes = [$plan];
        foreach ($plan['Plans'] ?? [] as $child) {
            \array_push($nodes, ...$this->nodes($child));
        }

        return $nodes;
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql): array
    {
        return \array_map(static fn(object $row): array => (array) $row, DB::select($sql, [self::FROM, self::BEFORE]));
    }
}
