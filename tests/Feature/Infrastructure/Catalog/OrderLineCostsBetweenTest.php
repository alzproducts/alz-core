<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\TestCase;

#[CoversNothing]
final class OrderLineCostsBetweenTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRelatedLinnworksOrders;

    private const string FROM = '2026-10-01 00:00:00+01';

    private const string BEFORE = '2026-11-01 00:00:00+00';

    private const array INSIDE = ['2026-10-01 00:00:00+01', '2026-10-31 23:59:59+00'];

    private const array OUTSIDE = ['2026-09-30 23:59:59+01', '2026-11-01 00:00:00+00'];

    private int $nextNumOrderId = 940_000_000;

    /** @var list<string> */
    private array $inside = [];

    /** @var list<string> */
    private array $outside = [];

    #[Test]
    public function the_function_returns_exactly_the_views_rows_for_lines_of_shopwired_orders_placed_in_range(): void
    {
        $this->seedDecisionTableOrders();
        $this->seedCancelledCopies();

        $expected = $this->rows('SELECT * FROM catalog.order_line_costs WHERE shopwired_order_line_id = ANY (?::uuid[])', [
            $this->uuidArray($this->inside),
        ]);
        $actual = $this->rows(
            'SELECT * FROM catalog.order_line_costs_between(?, ?) WHERE shopwired_order_line_id = ANY (?::uuid[])',
            [self::FROM, self::BEFORE, $this->uuidArray([...$this->inside, ...$this->outside])],
        );

        $this->assertSame($expected, $actual);
        $this->assertCount(\count($this->inside), $actual);
        $this->assertSame(
            ['linnworks_despatch', null],
            \array_values(\array_unique(\array_column($this->rows(
                'SELECT cost_source FROM catalog.order_line_costs WHERE shopwired_order_line_id = ANY (?::uuid[]) ORDER BY cost_source',
                [$this->uuidArray($this->inside)],
            ), 'cost_source'))),
        );
    }

    #[Test]
    public function the_order_lines_function_returns_exactly_the_views_rows_for_lines_of_surviving_orders_placed_in_range(): void
    {
        $this->seedDecisionTableOrders();
        $this->seedCancelledCopies();
        $seeded = $this->uuidArray([...$this->inside, ...$this->outside]);

        $expected = $this->rows(
            'SELECT v.* FROM catalog.shopwired_linnworks_order_lines v
             JOIN shopwired.order_products op ON op.id = v.shopwired_order_line_id
             JOIN shopwired.orders o ON o.external_id = op.order_external_id
             WHERE v.shopwired_order_line_id = ANY (?::uuid[]) AND o.order_placed_at >= ? AND o.order_placed_at < ?',
            [$seeded, self::FROM, self::BEFORE],
        );
        $actual = $this->rows(
            'SELECT * FROM catalog.shopwired_linnworks_order_lines_between(?, ?) WHERE shopwired_order_line_id = ANY (?::uuid[])',
            [self::FROM, self::BEFORE, $seeded],
        );

        $this->assertSame($expected, $actual);
        $this->assertNotSame([], \array_filter(\array_column($actual, 'despatch_unit_cost')));
    }

    #[Test]
    public function the_line_items_function_plans_every_call_for_its_own_range(): void
    {
        $function = $this->rows(
            "SELECT l.lanname AS language, 'plan_cache_mode=force_custom_plan' = ANY (p.proconfig) AS custom_plan
             FROM pg_proc p JOIN pg_language l ON l.oid = p.prolang
             WHERE p.oid = 'catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz)'::regprocedure",
            [],
        );

        // intentional: Postgres 17 ignores plan_cache_mode for a SQL-language function's body.
        $this->assertSame([['language' => 'plpgsql', 'custom_plan' => true]], $function);
    }

    /**
     * Every decision-table row placed once inside and once outside the range, each sale holding one line whose SKU
     * its original and target Linnworks orders despatch, with every related order dated outside the range.
     */
    private function seedDecisionTableOrders(): void
    {
        $externalId = 2_100_003_000;
        foreach (\array_keys(self::DECISION_TABLE) as $index => $row) {
            foreach ([self::INSIDE[$index % 2] => true, self::OUTSIDE[$index % 2] => false] as $placedAt => $inRange) {
                $externalId++;
                [$original, $target] = $this->decisionTableFixture($row, $externalId, $externalId - 2_095_000_000, $placedAt, '2025-01-15 10:00:00+00');
                $sku = 'C' . $externalId;
                $this->line($externalId, $sku, $inRange);
                $this->linnworksItem($original, $sku, '2.5000');
                if ($target !== $original) {
                    $this->linnworksItem($target, $sku, '4.0000', 3);
                }
            }
        }
    }

    /**
     * Two references, each with a cancelled and a surviving copy on either side of the range start, and a Linnworks
     * order despatching the surviving copy's SKU.
     */
    private function seedCancelledCopies(): void
    {
        $this->shopwiredOrder(2_100_003_901, 5_103_901, 'cancelled', '2026-10-15 10:00:00+00');
        $this->line(2_100_003_901, 'X901', true);
        $this->shopwiredOrder(2_100_003_902, 5_103_901, placedAt: '2026-11-15 10:00:00+00');
        $this->line(2_100_003_902, 'X901', false);
        $this->linnworksItem($this->linnworksOrder('2100003902', 'A5103901'), 'X901', '1.2500');

        $this->shopwiredOrder(2_100_003_903, 5_103_903, 'cancelled', '2026-09-15 10:00:00+00');
        $this->line(2_100_003_903, 'X903', false);
        $this->shopwiredOrder(2_100_003_904, 5_103_903, placedAt: '2026-10-15 10:00:00+00');
        $this->line(2_100_003_904, 'X903', true);
        $this->linnworksItem($this->linnworksOrder('2100003904', 'A5103903'), 'X903', '1.7500');
    }

    private function line(int $externalId, string $sku, bool $inRange): void
    {
        $lineId = $this->shopwiredLine($externalId, $sku);
        if ($inRange) {
            $this->inside[] = $lineId;
        } else {
            $this->outside[] = $lineId;
        }
    }

    /**
     * @param list<mixed> $bindings
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $bindings): array
    {
        $rows = \array_map(static fn(object $row): array => (array) $row, DB::select($sql, $bindings));
        \usort($rows, static fn(array $a, array $b): int => \json_encode($a) <=> \json_encode($b));

        return $rows;
    }

    /** @param list<string> $ids */
    private function uuidArray(array $ids): string
    {
        return '{' . \implode(',', $ids) . '}';
    }
}
