<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class ShopwiredLinnworksRelatedOrdersViewTest extends TestCase
{
    use DatabaseTransactions;

    private const string VIEW = 'catalog.shopwired_linnworks_related_orders';

    private const string SPLIT = 'SPLIT';

    private const string MERGE = 'ORDER MERGE';

    private const string RESEND = 'Order item resend';

    private const string EXCHANGE = 'Order item exchange';

    private int $nextNumOrderId = 900_000_000;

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
            $mergedPiece => ['merged', 3, $merged],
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
    public function an_order_reached_by_both_sale_and_resend_paths_takes_the_sale_type_and_depth(): void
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

        $this->assertSame(['merged', 3, $firstMerge], $rows[$mergedPiece]);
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
    public function an_order_reached_through_both_a_resend_and_an_exchange_is_a_resend(): void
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

        $this->assertSame(['resend', 2, $resend], $this->rowsFor(2_100_000_019)[$merged]);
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

    private function shopwiredOrder(int $externalId, int $reference, string $lifecycleStatus = 'processing'): void
    {
        DB::table('shopwired.orders')->insert([
            'external_id' => $externalId,
            'reference' => $reference,
            'total' => '10.000000',
            'sub_total_net' => '10.000000',
            'shipping_total_net' => '0.000000',
            'status_name' => 'Processing',
            'status_type' => 'processing',
            'lifecycle_status' => $lifecycleStatus,
            'customer_id' => 1,
            'customer_type' => 1,
            'billing_name' => 'Test Buyer',
            'billing_email' => 'buyer@example.test',
            'billing_address_line1' => '1 Test Street',
            'billing_city' => 'Testville',
            'billing_postcode' => 'TE1 1ST',
            'billing_country' => 'United Kingdom',
            'delivery_name' => 'Test Buyer',
            'delivery_email' => 'buyer@example.test',
            'delivery_address_line1' => '1 Test Street',
            'delivery_city' => 'Testville',
            'delivery_postcode' => 'TE1 1ST',
            'delivery_country' => 'United Kingdom',
            'shipping_charge_net' => '0.000000',
            'payment_method' => 'card',
            'order_placed_at' => '2026-11-01 10:00:00+00',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);
    }

    /** Orders are numbered in creation order unless a test pins the number. */
    private function linnworksOrder(?string $secondaryReference, string $referenceNum, ?int $numOrderId = null): string
    {
        $linnworksOrderId = (string) Str::uuid();

        DB::table('linnworks.orders')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_order_id' => $linnworksOrderId,
            'num_order_id' => $numOrderId ?? $this->nextNumOrderId++,
            'processed' => false,
            'last_updated' => '2026-11-01 10:00:00+00',
            'reference_num' => $referenceNum,
            'external_reference_num' => '',
            'secondary_reference' => $secondaryReference,
            'status' => 1,
            'is_cancelled' => false,
            'source' => 'SHOPWIRED',
            'sub_source' => '',
            'fulfilment_location_id' => (string) Str::uuid(),
            'folder_names' => '[]',
            'total_charge' => '10.00',
            'subtotal' => '10.00',
            'tax' => '0.00',
            'payment_method' => 'card',
            'payment_method_id' => (string) Str::uuid(),
            'currency' => 'GBP',
            'postal_service_name' => '',
            'vendor' => '',
            'postage_cost' => '0.00',
            'postage_cost_ex_tax' => '0.00',
            'tracking_number' => '',
            'channel_buyer_name' => '',
            'ship_email' => '',
            'ship_full_name' => '',
            'ship_company' => '',
            'ship_address1' => '',
            'ship_address2' => '',
            'ship_address3' => '',
            'ship_town' => '',
            'ship_postcode' => '',
            'ship_country' => '',
            'bill_full_name' => '',
            'bill_company' => '',
            'bill_address1' => '',
            'bill_address2' => '',
            'bill_address3' => '',
            'bill_town' => '',
            'bill_postcode' => '',
            'bill_country' => '',
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);

        return $linnworksOrderId;
    }

    private function relation(string $linkType, string $parent, string $child): void
    {
        DB::table('linnworks.order_relations')->insert([
            'id' => (string) Str::uuid(),
            'linnworks_relation_id' => (string) Str::uuid(),
            'parent_linnworks_order_id' => $parent,
            'child_linnworks_order_id' => $child,
            'link_type' => $linkType,
            'created_at' => '2026-11-01 10:00:00+00',
            'updated_at' => '2026-11-01 10:00:00+00',
        ]);
    }
}
