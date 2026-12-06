<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\TestCase;

#[CoversNothing]
final class ShopwiredLinnworksRelatedOrdersViewTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRelatedLinnworksOrders;

    private const string VIEW = 'catalog.shopwired_linnworks_related_orders';

    private int $nextNumOrderId = 900_000_000;

    /** @return iterable<string, array{string, string}> */
    public static function decisionTableRows(): iterable
    {
        foreach (self::DECISION_TABLE as $row => $class) {
            yield "{$row} gives {$class}" => [$row, $class];
        }
    }

    #[Test]
    #[DataProvider('decisionTableRows')]
    public function each_decision_table_row_gives_its_fixture_order_that_rows_class(string $row, string $class): void
    {
        $externalId = 2_100_001_000 + (int) \mb_substr($row, 1);
        [, $target] = $this->decisionTableFixture($row, $externalId, $externalId - 2_095_000_000);

        $this->assertSame($class, $this->rowsFor($externalId)[$target][0]);
    }

    #[Test]
    public function a_resend_child_carrying_the_sales_reference_is_a_resend_under_the_original(): void
    {
        $this->shopwiredOrder(2_100_001_101, 5_101_101);
        $original = $this->linnworksOrder('2100001101', 'A5101101');
        $resend = $this->linnworksOrder('2100001101', 'A5101101');
        $this->relation(self::RESEND, $original, $resend);

        $this->assertSame(['resend', 1, $original], $this->rowsFor(2_100_001_101)[$resend]);
    }

    #[Test]
    public function an_exchange_child_carrying_the_sales_reference_is_an_exchange(): void
    {
        $this->shopwiredOrder(2_100_001_102, 5_101_102);
        $original = $this->linnworksOrder('2100001102', 'A5101102');
        $exchange = $this->linnworksOrder('2100001102', 'A5101102');
        $this->relation(self::EXCHANGE, $original, $exchange);

        $this->assertSame('exchange', $this->rowsFor(2_100_001_102)[$exchange][0]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function returnRowsWithoutRelation(): iterable
    {
        yield 'row type 2 is a resend' => ['2', 'resend'];
        yield 'row type 1 is an exchange' => ['1', 'exchange'];
        yield 'row type RESEND is a resend' => ['RESEND', 'resend'];
        yield 'row type EXCHANGE is an exchange' => ['EXCHANGE', 'exchange'];
        yield 'row type 0 is no evidence' => ['0', 'direct'];
        yield 'an unknown row type is unclassified' => ['9', 'unclassified'];
    }

    #[Test]
    #[DataProvider('returnRowsWithoutRelation')]
    public function a_reference_matched_order_named_by_a_return_row_and_no_relation_takes_the_rows_class(
        string $rowType,
        string $class,
    ): void {
        $this->shopwiredOrder(2_100_001_103, 5_101_103);
        $original = $this->linnworksOrder('2100001103', 'A5101103');
        $named = $this->linnworksOrder('2100001103', 'A5101103');
        $this->returnRow($rowType, $original, $named);

        $this->assertSame($class, $this->rowsFor(2_100_001_103)[$named][0]);
    }

    #[Test]
    public function a_deleted_resend_row_is_no_evidence(): void
    {
        $this->shopwiredOrder(2_100_001_104, 5_101_104);
        $original = $this->linnworksOrder('2100001104', 'A5101104');
        $named = $this->linnworksOrder('2100001104', 'A5101104');
        $this->returnRow('2', $original, $named, deleted: true);

        $this->assertSame(['direct', 0, null], $this->rowsFor(2_100_001_104)[$named]);
    }

    #[Test]
    public function an_order_reached_only_through_an_unknown_relation_type_is_unclassified(): void
    {
        $this->shopwiredOrder(2_100_001_105, 5_101_105);
        $original = $this->linnworksOrder('2100001105', 'A5101105');
        $other = $this->linnworksOrder(null, 'OTHER');
        $this->relation('Order item replacement', $original, $other);

        $this->assertSame(['unclassified', 1, $original], $this->rowsFor(2_100_001_105)[$other]);
    }

    #[Test]
    public function an_exchange_row_outranks_a_resend_relation_naming_the_same_child(): void
    {
        $this->shopwiredOrder(2_100_001_106, 5_101_106);
        $original = $this->linnworksOrder('2100001106', 'A5101106');
        $child = $this->linnworksOrder(null, 'EXCHANGE');
        $this->relation(self::RESEND, $original, $child);
        $this->returnRow('1', $original, $child);

        $this->assertSame(['exchange', 1, $original], $this->rowsFor(2_100_001_106)[$child]);
        $this->assertSame(1, $this->rowCount(2_100_001_106, $child));
    }

    #[Test]
    public function an_unmatched_split_child_is_split(): void
    {
        $this->shopwiredOrder(2_100_001_107, 5_101_107);
        $original = $this->linnworksOrder('2100001107', 'A5101107');
        $piece = $this->linnworksOrder(null, 'PIECE');
        $this->relation(self::SPLIT, $original, $piece);

        $this->assertSame(['split', 1, $original], $this->rowsFor(2_100_001_107)[$piece]);
    }

    #[Test]
    public function the_unmatched_split_child_of_a_reference_matched_resend_is_a_resend_at_depth_two(): void
    {
        $this->shopwiredOrder(2_100_001_108, 5_101_108);
        $original = $this->linnworksOrder('2100001108', 'A5101108');
        $resend = $this->linnworksOrder('2100001108', 'A5101108');
        $piece = $this->linnworksOrder(null, 'PIECE');
        $this->relation(self::RESEND, $original, $resend);
        $this->relation(self::SPLIT, $resend, $piece);

        $this->assertSame(['resend', 2, $resend], $this->rowsFor(2_100_001_108)[$piece]);
    }

    #[Test]
    public function the_reference_matched_split_child_of_a_reference_matched_resend_is_a_resend_at_depth_two(): void
    {
        $this->shopwiredOrder(2_100_001_109, 5_101_109);
        $original = $this->linnworksOrder('2100001109', 'A5101109');
        $resend = $this->linnworksOrder('2100001109', 'A5101109');
        $piece = $this->linnworksOrder('2100001109', 'A5101109');
        $this->relation(self::RESEND, $original, $resend);
        $this->relation(self::SPLIT, $resend, $piece);

        $this->assertSame(['resend', 2, $resend], $this->rowsFor(2_100_001_109)[$piece]);
        $this->assertSame(1, $this->rowCount(2_100_001_109, $piece));
    }

    #[Test]
    public function a_return_row_of_a_return_only_type_is_no_edge(): void
    {
        $this->shopwiredOrder(2_100_001_110, 5_101_110);
        $original = $this->linnworksOrder('2100001110', 'A5101110');
        $other = $this->linnworksOrder(null, 'OTHER');
        $this->returnRow('RETURN', $original, $other);

        $this->assertSame([$original], \array_keys($this->rowsFor(2_100_001_110)));
    }

    #[Test]
    public function the_reference_matched_merge_parent_of_a_resend_is_a_resend(): void
    {
        $this->shopwiredOrder(2_100_001_111, 5_101_111);
        $original = $this->linnworksOrder('2100001111', 'A5101111');
        $resend = $this->linnworksOrder(null, 'RESEND');
        $merged = $this->linnworksOrder('2100001111', 'A5101111');
        $this->relation(self::RESEND, $original, $resend);
        $this->relation(self::MERGE, $merged, $resend);

        $this->assertSame(['resend', 2, $resend], $this->rowsFor(2_100_001_111)[$merged]);
        $this->assertSame(1, $this->rowCount(2_100_001_111, $merged));
    }

    #[Test]
    public function the_reference_matched_merge_parent_of_the_original_is_direct_at_depth_zero(): void
    {
        $this->shopwiredOrder(2_100_001_112, 5_101_112);
        $original = $this->linnworksOrder('2100001112', 'A5101112');
        $merged = $this->linnworksOrder('2100001112', 'A5101112');
        $this->relation(self::MERGE, $merged, $original);

        $this->assertSame(['direct', 0, null], $this->rowsFor(2_100_001_112)[$merged]);
        $this->assertSame(1, $this->rowCount(2_100_001_112, $merged));
    }

    #[Test]
    public function an_order_naming_the_shopwired_external_id_is_direct(): void
    {
        $this->shopwiredOrder(2_100_000_001, 5_100_001);
        $order = $this->linnworksOrder('2100000001', 'A5100001');

        $this->assertSame([$order => ['direct', 0, null]], $this->rowsFor(2_100_000_001));
    }

    #[Test]
    public function an_order_whose_secondary_reference_repeats_its_reference_num_matches_by_reference(): void
    {
        $this->shopwiredOrder(2_100_000_002, 5_100_002);
        $order = $this->linnworksOrder('A5100002', 'A5100002');

        $this->assertSame([$order => ['direct', 0, null]], $this->rowsFor(2_100_000_002));
    }

    #[Test]
    public function an_order_naming_a_superseded_external_id_pairs_with_the_surviving_order(): void
    {
        $this->shopwiredOrder(2_100_000_003, 5_100_003, 'cancelled');
        $this->shopwiredOrder(2_100_000_004, 5_100_003);
        $order = $this->linnworksOrder('2100000003', 'A5100003');

        $this->assertSame([$order => ['direct', 0, null]], $this->rowsFor(2_100_000_004));
        $this->assertSame([], $this->rowsFor(2_100_000_003));
    }

    #[Test]
    public function a_split_child_carrying_the_reference_is_split_at_depth_one(): void
    {
        $this->shopwiredOrder(2_100_000_005, 5_100_005);
        $original = $this->linnworksOrder('2100000005', 'A5100005');
        $piece = $this->linnworksOrder('2100000005', 'A5100005');
        $this->relation(self::SPLIT, $original, $piece);

        $this->assertSame([
            $original => ['direct', 0, null],
            $piece => ['split', 1, $original],
        ], $this->rowsFor(2_100_000_005));
    }

    #[Test]
    public function merged_originals_are_merge_sources_and_the_merged_order_appears_under_each_shopwired_order(): void
    {
        $this->shopwiredOrder(2_100_000_006, 5_100_006);
        $this->shopwiredOrder(2_100_000_007, 5_100_007);
        $first = $this->linnworksOrder('2100000006', 'A5100006');
        $second = $this->linnworksOrder('2100000007', 'A5100007');
        $merged = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::MERGE, $merged, $first);
        $this->relation(self::MERGE, $merged, $second);

        $this->assertSame([
            $first => ['merge_source', 0, $merged],
            $merged => ['merged', 1, $first],
        ], $this->rowsFor(2_100_000_006));
        $this->assertSame([
            $second => ['merge_source', 0, $merged],
            $merged => ['merged', 1, $second],
        ], $this->rowsFor(2_100_000_007));
    }

    #[Test]
    public function a_merged_order_merged_again_is_a_merge_source(): void
    {
        $this->shopwiredOrder(2_100_000_008, 5_100_008);
        $original = $this->linnworksOrder('2100000008', 'A5100008');
        $firstMerge = $this->linnworksOrder(null, 'MERGED');
        $secondMerge = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::MERGE, $firstMerge, $original);
        $this->relation(self::MERGE, $secondMerge, $firstMerge);

        $rows = $this->rowsFor(2_100_000_008);

        $this->assertSame(['merge_source', 1, $secondMerge], $rows[$firstMerge]);
        $this->assertSame(['merged', 2, $firstMerge], $rows[$secondMerge]);
    }

    #[Test]
    public function a_split_merge_split_chain_classifies_each_order(): void
    {
        $this->shopwiredOrder(2_100_000_009, 5_100_009);
        $original = $this->linnworksOrder('2100000009', 'A5100009');
        $piece = $this->linnworksOrder('2100000009', 'A5100009');
        $merged = $this->linnworksOrder(null, 'MERGED');
        $mergedPiece = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::SPLIT, $original, $piece);
        $this->relation(self::MERGE, $merged, $piece);
        $this->relation(self::SPLIT, $merged, $mergedPiece);

        $this->assertSame([
            $original => ['direct', 0, null],
            $piece => ['merge_source', 1, $merged],
            $merged => ['merged', 2, $piece],
            $mergedPiece => ['split', 3, $merged],
        ], $this->rowsFor(2_100_000_009));
    }

    #[Test]
    public function resend_and_exchange_children_take_their_relation_type(): void
    {
        $this->shopwiredOrder(2_100_000_010, 5_100_010);
        $original = $this->linnworksOrder('2100000010', 'A5100010');
        $resend = $this->linnworksOrder(null, 'RESEND-1');
        $exchange = $this->linnworksOrder(null, 'EXCHANGE-1');
        $this->relation(self::RESEND, $original, $resend);
        $this->relation(self::EXCHANGE, $original, $exchange);

        $this->assertSame([
            $original => ['direct', 0, null],
            $resend => ['resend', 1, $original],
            $exchange => ['exchange', 1, $original],
        ], $this->rowsFor(2_100_000_010));
    }

    #[Test]
    public function a_merged_resend_is_a_merge_source_and_its_merged_order_is_a_resend(): void
    {
        $this->shopwiredOrder(2_100_000_011, 5_100_011);
        $original = $this->linnworksOrder('2100000011', 'A5100011');
        $resend = $this->linnworksOrder(null, 'RESEND-2');
        $merged = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::RESEND, $original, $resend);
        $this->relation(self::MERGE, $merged, $resend);

        $rows = $this->rowsFor(2_100_000_011);

        $this->assertSame(['merge_source', 1, $merged], $rows[$resend]);
        $this->assertSame(['resend', 2, $resend], $rows[$merged]);
    }

    #[Test]
    public function a_merged_away_resend_of_a_resend_carrying_the_reference_keeps_its_root_depth(): void
    {
        $this->shopwiredOrder(2_100_007_001, 5_107_001);
        $original = $this->linnworksOrder('2100007001', 'A5107001');
        $firstResend = $this->linnworksOrder(null, 'RESEND-7A');
        $secondResend = $this->linnworksOrder('2100007001', 'A5107001');
        $merged = $this->linnworksOrder(null, 'MERGED-7');
        $this->relation(self::RESEND, $original, $firstResend);
        $this->relation(self::RESEND, $firstResend, $secondResend);
        $this->relation(self::MERGE, $merged, $secondResend);

        $this->assertSame(['merge_source', 2, $merged], $this->rowsFor(2_100_007_001)[$secondResend]);
    }

    #[Test]
    public function an_order_reached_by_both_sale_and_resend_paths_takes_its_resend_evidence_and_depth(): void
    {
        $this->shopwiredOrder(2_100_000_012, 5_100_012);
        $original = $this->linnworksOrder('2100000012', 'A5100012');
        $piece = $this->linnworksOrder('2100000012', 'A5100012');
        $firstMerge = $this->linnworksOrder(null, 'MERGED');
        $mergedPiece = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::SPLIT, $original, $piece);
        $this->relation(self::MERGE, $firstMerge, $piece);
        $this->relation(self::SPLIT, $firstMerge, $mergedPiece);
        $this->relation(self::RESEND, $original, $mergedPiece);

        $rows = $this->rowsFor(2_100_000_012);

        $this->assertSame(['resend', 1, $original], $rows[$mergedPiece]);
        $this->assertSame(1, $this->rowCount(2_100_000_012, $mergedPiece));
    }

    #[Test]
    public function an_original_merged_into_two_orders_names_the_lower_numbered_merge_parent(): void
    {
        $this->shopwiredOrder(2_100_000_013, 5_100_013);
        $original = $this->linnworksOrder('2100000013', 'A5100013');
        $higher = $this->linnworksOrder(null, 'MERGED', 900_500_002);
        $lower = $this->linnworksOrder(null, 'MERGED', 900_500_001);
        $this->relation(self::MERGE, $higher, $original);
        $this->relation(self::MERGE, $lower, $original);

        $rows = $this->rowsFor(2_100_000_013);

        $this->assertSame(['merge_source', 0, $lower], $rows[$original]);
        $this->assertSame(1, $this->rowCount(2_100_000_013, $original));
    }

    #[Test]
    public function a_relation_cycle_ends_the_walk_with_one_row_per_order(): void
    {
        $this->shopwiredOrder(2_100_000_014, 5_100_014);
        $original = $this->linnworksOrder('2100000014', 'A5100014');
        $other = $this->linnworksOrder(null, 'OTHER-1');
        $this->relation(self::RESEND, $original, $other);
        $this->relation(self::RESEND, $other, $original);

        $rows = $this->rowsFor(2_100_000_014);

        $this->assertSame([$original, $other], \array_keys($rows));
        $this->assertSame(1, $this->rowCount(2_100_000_014, $original));
        $this->assertSame(1, $this->rowCount(2_100_000_014, $other));
    }

    #[Test]
    public function references_that_are_not_shopwired_ids_compare_as_text_and_match_nothing(): void
    {
        $this->shopwiredOrder(99_999, 1_234_567);
        $orders = [
            $this->linnworksOrder('026-1234567-1234567', '026-1234567-1234567'),
            $this->linnworksOrder('99999999999', 'A99999999999'),
            $this->linnworksOrder('A-1', 'AX12'),
        ];

        $matched = DB::table(self::VIEW)->whereIn('linnworks_order_id', $orders)->count();

        $this->assertSame(0, $matched);
    }

    #[Test]
    public function a_merge_into_an_order_not_yet_synced_keeps_the_absent_parent_and_lists_no_merged_order(): void
    {
        $this->shopwiredOrder(2_100_000_015, 5_100_015);
        $original = $this->linnworksOrder('2100000015', 'A5100015');
        $absent = (string) Str::uuid();
        $this->relation(self::MERGE, $absent, $original);

        $this->assertSame([$original => ['merge_source', 0, $absent]], $this->rowsFor(2_100_000_015));
    }

    #[Test]
    public function a_split_piece_of_an_absent_original_and_its_merged_order_have_null_depth(): void
    {
        $this->shopwiredOrder(2_100_000_016, 5_100_016);
        $absent = (string) Str::uuid();
        $piece = $this->linnworksOrder('2100000016', 'A5100016');
        $merged = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::SPLIT, $absent, $piece);
        $this->relation(self::MERGE, $merged, $piece);

        $rows = $this->rowsFor(2_100_000_016);

        $this->assertSame(['merge_source', null, $merged], $rows[$piece]);
        $this->assertSame(['merged', null, $piece], $rows[$merged]);
    }

    #[Test]
    public function a_split_piece_of_an_absent_original_is_split_with_null_depth(): void
    {
        $this->shopwiredOrder(2_100_000_017, 5_100_017);
        $absent = (string) Str::uuid();
        $piece = $this->linnworksOrder('2100000017', 'A5100017');
        $this->relation(self::SPLIT, $absent, $piece);

        $this->assertSame([$piece => ['split', null, $absent]], $this->rowsFor(2_100_000_017));
    }

    #[Test]
    public function a_merged_order_reached_from_two_matched_originals_names_the_lower_numbered_one(): void
    {
        $this->shopwiredOrder(2_100_000_018, 5_100_018);
        $higher = $this->linnworksOrder('2100000018', 'A5100018', 900_600_200);
        $lower = $this->linnworksOrder('2100000018', 'A5100018', 900_600_100);
        $merged = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::MERGE, $merged, $higher);
        $this->relation(self::MERGE, $merged, $lower);

        $this->assertSame(['merged', 1, $lower], $this->rowsFor(2_100_000_018)[$merged]);
    }

    #[Test]
    public function an_order_merged_from_both_a_resend_and_an_exchange_is_unclassified(): void
    {
        $this->shopwiredOrder(2_100_000_019, 5_100_019);
        $original = $this->linnworksOrder('2100000019', 'A5100019');
        $resend = $this->linnworksOrder(null, 'RESEND-4', 900_700_200);
        $exchange = $this->linnworksOrder(null, 'EXCHANGE-2', 900_700_100);
        $merged = $this->linnworksOrder(null, 'MERGED');
        $this->relation(self::RESEND, $original, $resend);
        $this->relation(self::EXCHANGE, $original, $exchange);
        $this->relation(self::MERGE, $merged, $resend);
        $this->relation(self::MERGE, $merged, $exchange);

        $this->assertSame(['unclassified', 2, $exchange], $this->rowsFor(2_100_000_019)[$merged]);
    }

    #[Test]
    public function the_view_exposes_no_reference_or_cancelled_column(): void
    {
        $exposed = DB::table('information_schema.columns')
            ->where('table_schema', 'catalog')
            ->where('table_name', 'shopwired_linnworks_related_orders')
            ->whereIn('column_name', ['reference', 'reference_num', 'secondary_reference', 'is_cancelled'])
            ->pluck('column_name')
            ->all();

        $this->assertNotSame([], $this->viewColumns());
        $this->assertSame([], $exposed);
    }

    #[Test]
    public function the_agent_read_role_can_select_every_view_column(): void
    {
        $columns = $this->viewColumns();
        $unreadable = \array_values(\array_filter(
            $columns,
            static function (string $column): bool {
                $row = DB::selectOne(
                    "SELECT has_column_privilege('agent_readonly', ?, ?, 'SELECT') AS readable",
                    [self::VIEW, $column],
                );

                return !(bool) ($row->readable ?? false);
            },
        ));

        $this->assertNotSame([], $columns);
        $this->assertSame([], $unreadable);
    }

    #[Test]
    public function the_view_comment_says_a_listed_order_is_not_proven_to_hold_the_sales_lines(): void
    {
        $row = DB::selectOne('SELECT obj_description(?::regclass, \'pg_class\') AS comment', [self::VIEW]);

        $this->assertNotNull($row);
        $this->assertIsString($row->comment);
        $this->assertStringContainsString('not proven to hold its lines', $row->comment);
    }

    /** @return list<string> */
    private function viewColumns(): array
    {
        /** @var list<string> */
        return DB::table('information_schema.columns')
            ->where('table_schema', 'catalog')
            ->where('table_name', 'shopwired_linnworks_related_orders')
            ->orderBy('ordinal_position')
            ->pluck('column_name')
            ->all();
    }

    /** @return array<string, array{string, int|null, string|null}> */
    private function rowsFor(int $shopwiredExternalId): array
    {
        $rows = DB::table(self::VIEW . ' as v')
            ->join('linnworks.orders as o', 'o.linnworks_order_id', '=', 'v.linnworks_order_id')
            ->where('v.shopwired_order_external_id', $shopwiredExternalId)
            ->orderBy('o.num_order_id')
            ->get(['v.linnworks_order_id', 'v.link_type', 'v.depth', 'v.parent_linnworks_order_id']);

        $byOrder = [];
        foreach ($rows as $row) {
            /** @var object{linnworks_order_id: string, link_type: string, depth: int|null, parent_linnworks_order_id: string|null} $row */
            $byOrder[$row->linnworks_order_id] = [$row->link_type, $row->depth, $row->parent_linnworks_order_id];
        }

        return $byOrder;
    }

    private function rowCount(int $shopwiredExternalId, string $linnworksOrderId): int
    {
        return DB::table(self::VIEW)
            ->where('shopwired_order_external_id', $shopwiredExternalId)
            ->where('linnworks_order_id', $linnworksOrderId)
            ->count();
    }
}
