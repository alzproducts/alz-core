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
final class ShopwiredLinnworksRelatedOrdersBetweenTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRelatedLinnworksOrders;

    private const string FROM = '2026-10-01 00:00:00+01';

    private const string BEFORE = '2026-11-01 00:00:00+00';

    /** Placements just inside and just outside [FROM, BEFORE). */
    private const array INSIDE = ['2026-10-01 00:00:00+01', '2026-10-31 23:59:59+00'];

    private const array OUTSIDE = ['2026-09-30 23:59:59+01', '2026-11-01 00:00:00+00'];

    private int $nextNumOrderId = 930_000_000;

    #[Test]
    public function the_function_returns_exactly_the_views_rows_for_shopwired_orders_placed_in_range(): void
    {
        $inside = [];
        $outside = [];
        $externalId = 2_100_002_000;
        foreach (\array_keys(self::DECISION_TABLE) as $index => $row) {
            foreach ([self::INSIDE[$index % 2] => true, self::OUTSIDE[$index % 2] => false] as $placedAt => $inRange) {
                $externalId++;
                $this->decisionTableFixture($row, $externalId, $externalId - 2_095_000_000, $placedAt, '2025-01-15 10:00:00+00');
                if ($inRange) {
                    $inside[] = $externalId;
                } else {
                    $outside[] = $externalId;
                }
            }
        }

        $expected = $this->rows(
            'SELECT * FROM catalog.shopwired_linnworks_related_orders WHERE shopwired_order_external_id = ANY (?::int[])',
            [$this->intArray($inside)],
        );
        $actual = $this->rows(
            'SELECT * FROM catalog.shopwired_linnworks_related_orders_between(?, ?) WHERE shopwired_order_external_id = ANY (?::int[])',
            [self::FROM, self::BEFORE, $this->intArray([...$inside, ...$outside])],
        );

        $this->assertSame($expected, $actual);
        $this->assertSame($this->distinct(\array_values(self::DECISION_TABLE)), $this->distinct(\array_column($expected, 'link_type')));
        $this->assertSame(\count($outside), \count(\array_unique(\array_column($this->rows(
            'SELECT * FROM catalog.shopwired_linnworks_related_orders WHERE shopwired_order_external_id = ANY (?::int[])',
            [$this->intArray($outside)],
        ), 'shopwired_order_external_id'))));
    }

    #[Test]
    public function an_order_naming_an_earlier_sale_by_secondary_reference_is_not_paired_with_an_in_range_sale_by_reference(): void
    {
        $this->shopwiredOrder(2_100_002_901, 5_102_901, placedAt: '2026-09-15 10:00:00+00');
        $this->shopwiredOrder(2_100_002_902, 5_102_902, placedAt: '2026-10-15 10:00:00+00');
        $order = $this->linnworksOrder('2100002901', 'A5102902');

        $ranged = $this->rows(
            'SELECT shopwired_order_external_id FROM catalog.shopwired_linnworks_related_orders_between(?, ?) WHERE linnworks_order_id = ?',
            [self::FROM, self::BEFORE, $order],
        );
        $unbounded = $this->rows(
            'SELECT shopwired_order_external_id FROM catalog.shopwired_linnworks_related_orders WHERE linnworks_order_id = ?',
            [$order],
        );

        $this->assertSame([], $ranged);
        $this->assertSame([['shopwired_order_external_id' => 2_100_002_901]], $unbounded);
    }

    #[Test]
    public function a_cancelled_copy_placed_in_range_whose_surviving_copy_is_placed_after_it_gives_no_rows(): void
    {
        $this->shopwiredOrder(2_100_002_903, 5_102_903, 'cancelled', '2026-10-15 10:00:00+00');
        $this->shopwiredOrder(2_100_002_904, 5_102_903, placedAt: '2026-11-15 10:00:00+00');
        $this->linnworksOrder('2100002903', 'A5102903');

        $ranged = $this->rows(
            'SELECT shopwired_order_external_id FROM catalog.shopwired_linnworks_related_orders_between(?, ?)
             WHERE shopwired_order_external_id IN (2100002903, 2100002904)',
            [self::FROM, self::BEFORE],
        );
        $unbounded = $this->rows(
            'SELECT shopwired_order_external_id FROM catalog.shopwired_linnworks_related_orders
             WHERE shopwired_order_external_id IN (2100002903, 2100002904)',
            [],
        );

        $this->assertSame([], $ranged);
        $this->assertSame([['shopwired_order_external_id' => 2_100_002_904]], $unbounded);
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

    /**
     * @param list<mixed> $values
     *
     * @return list<mixed>
     */
    private function distinct(array $values): array
    {
        $values = \array_values(\array_unique($values));
        \sort($values);

        return $values;
    }

    /** @param list<int> $ids */
    private function intArray(array $ids): string
    {
        return '{' . \implode(',', $ids) . '}';
    }
}
