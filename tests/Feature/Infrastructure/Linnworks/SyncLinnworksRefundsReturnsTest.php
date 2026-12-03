<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Linnworks\UseCases\SyncOrderRefundsAndReturnsUseCase;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksRefundsReturnsJob;
use App\Infrastructure\Linnworks\Clients\DashboardsClient;
use App\Infrastructure\Linnworks\Clients\OrderDashboardsClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Queries\OrderRefundHeadersQuery;
use App\Infrastructure\Linnworks\Queries\OrderRefundsQuery;
use App\Infrastructure\Linnworks\Queries\OrderReturnsQuery;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRefundHeaderRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRefundRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderReturnRepository;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

#[CoversClass(SyncOrderRefundsAndReturnsUseCase::class)]
#[CoversClass(EloquentOrderRefundHeaderRepository::class)]
#[CoversClass(EloquentOrderRefundRepository::class)]
#[CoversClass(EloquentOrderReturnRepository::class)]
#[CoversClass(OrderRefundHeadersQuery::class)]
#[CoversClass(OrderRefundsQuery::class)]
#[CoversClass(OrderReturnsQuery::class)]
final class SyncLinnworksRefundsReturnsTest extends TestCase
{
    use DatabaseTransactions;

    private const string HEADERS = 'linnworks.order_refund_headers';

    private const string REFUNDS = 'linnworks.order_refunds';

    private const string RETURNS = 'linnworks.order_returns';

    private const array KEYS = [
        self::HEADERS => ['pkRefundHeaderId', 'pk_refund_header_id'],
        self::REFUNDS => ['pkRefundRowId', 'pk_refund_row_id'],
        self::RETURNS => ['pkReturnId', 'pk_return_id'],
    ];

    /**
     * Every Linnworks column, by table: Linnworks name => [stored column, faked value, value read back from the store].
     */
    private const array FULL = [
        self::REFUNDS => [
            'HeaderActioned' => ['header_actioned', 'True', true],
            'pkRefundRowId' => ['pk_refund_row_id', '00000001-0000-4000-8000-000000000001', '00000001-0000-4000-8000-000000000001'],
            'fkOrderId' => ['fk_order_id', '00000002-0000-4000-8000-000000000002', '00000002-0000-4000-8000-000000000002'],
            'Reason' => ['reason', 'v3', 'v3'],
            'Amount' => ['amount', '12.345678', '12.345678'],
            'fkBankId' => ['fk_bank_id', '00000005-0000-4000-8000-000000000005', '00000005-0000-4000-8000-000000000005'],
            'fkOrderItemId' => ['fk_order_item_id', '00000006-0000-4000-8000-000000000006', '00000006-0000-4000-8000-000000000006'],
            'Actioned' => ['actioned', 'True', true],
            'AccountingExported' => ['accounting_exported', 'True', true],
            'CreateDate' => ['create_date', '2026-05-04T03:02:01.123', '2026-05-04 03:02:01.123'],
            'RefundReference' => ['refund_reference', 'v10', 'v10'],
            'CancellationQuantity' => ['cancellation_quantity', '1011', 1011],
            'fkOrderItemReturnId' => ['fk_order_item_return_id', '00000012-0000-4000-8000-000000000012', '00000012-0000-4000-8000-000000000012'],
            'ActionDate' => ['action_date', '2026-05-04T03:02:01.123', '2026-05-04 03:02:01.123'],
            'RefundStatus' => ['refund_status', 'v14', 'v14'],
            'ChannelReason' => ['channel_reason', 'v15', 'v15'],
            'ChannelReasonSec' => ['channel_reason_sec', 'v16', 'v16'],
            'RetryCount' => ['retry_count', '1017', 1017],
            'IsShippingRefund' => ['is_shipping_refund', 'True', true],
            'IsAdditionalRefund' => ['is_additional_refund', 'True', true],
            'IsChannelInitiated' => ['is_channel_initiated', 'True', true],
            'SubStatusTag' => ['sub_status_tag', 'v21', 'v21'],
            'fkRefundHeaderId' => ['fk_refund_header_id', '1022', 1022],
            'RefundedUnit' => ['refunded_unit', '123', 123],
            'Internal' => ['internal', 'True', true],
            'IgnoredValidation' => ['ignored_validation', 'True', true],
            'ReasonCategory' => ['reason_category', 'v26', 'v26'],
            'InsufficientRefundTag' => ['insufficient_refund_tag', 'v27', 'v27'],
            'InsufficientRefundNote' => ['insufficient_refund_note', 'v28', 'v28'],
        ],
        self::HEADERS => [
            'pkRefundHeaderId' => ['pk_refund_header_id', '1029', 1029],
            'fkOrderId' => ['fk_order_id', '00000030-0000-4000-8000-000000000030', '00000030-0000-4000-8000-000000000030'],
            'CreatedDate' => ['created_date', '2026-05-04T03:02:01.123', '2026-05-04 03:02:01.123'],
            'LastActionedDate' => ['last_actioned_date', '2026-05-04T03:02:01.123', '2026-05-04 03:02:01.123'],
            'NumOrderId' => ['num_order_id', '1033', 1033],
            'OrderSource' => ['order_source', 'v34', 'v34'],
            'OrderSubSource' => ['order_sub_source', 'v35', 'v35'],
            'Status' => ['status', '136', 136],
            'SubStatus' => ['sub_status', 'v37', 'v37'],
            'ExternalReference' => ['external_reference', 'v38', 'v38'],
            'Actioned' => ['actioned', 'True', true],
            'Amount' => ['amount', '12.345678', '12.345678'],
            'Currency' => ['currency', 'XYZ', 'XYZ'],
            'ChannelInitiated' => ['channel_initiated', 'True', true],
        ],
        self::RETURNS => [
            'pkReturnId' => ['pk_return_id', '1043', 1043],
            'RowType' => ['row_type', 'v44', 'v44'],
            'ReturnReference' => ['return_reference', 'v45', 'v45'],
            'fkOrderID' => ['fk_order_id', '00000046-0000-4000-8000-000000000046', '00000046-0000-4000-8000-000000000046'],
            'fkOrderItemRowId' => ['fk_order_item_row_id', '00000047-0000-4000-8000-000000000047', '00000047-0000-4000-8000-000000000047'],
            'ChannelReason' => ['channel_reason', 'v48', 'v48'],
            'ChannelReasonSec' => ['channel_reason_sec', 'v49', 'v49'],
            'Reason' => ['reason', 'v50', 'v50'],
            'Category' => ['category', 'v51', 'v51'],
            'ReturnQty' => ['return_qty', '1052', 1052],
            'fkReturnLocationId' => ['fk_return_location_id', '00000053-0000-4000-8000-000000000053', '00000053-0000-4000-8000-000000000053'],
            'Scrapped' => ['scrapped', 'True', true],
            'ScrapQty' => ['scrap_qty', '1055', 1055],
            'LastDate' => ['last_date', '2026-05-04T03:02:01.123', '2026-05-04 03:02:01.123'],
            'fkNewOrderId' => ['fk_new_order_id', '00000057-0000-4000-8000-000000000057', '00000057-0000-4000-8000-000000000057'],
            'fkNewOrderItemRowId' => ['fk_new_order_item_row_id', '00000058-0000-4000-8000-000000000058', '00000058-0000-4000-8000-000000000058'],
            'fkNewStockItemId' => ['fk_new_stock_item_id', '00000059-0000-4000-8000-000000000059', '00000059-0000-4000-8000-000000000059'],
            'NewQty' => ['new_qty', '1060', 1060],
            'PendingRefundAmount' => ['pending_refund_amount', '1.5', 1.5],
            'AdditionalCost' => ['additional_cost', '1.5', 1.5],
            'fkRefundRowId' => ['fk_refund_row_id', '00000063-0000-4000-8000-000000000063', '00000063-0000-4000-8000-000000000063'],
            'ReturnDate' => ['return_date', '2026-05-04T03:02:01.123', '2026-05-04 03:02:01.123'],
            'bLogicalDelete' => ['b_logical_delete', 'True', true],
            'fkOrderItemBatchId' => ['fk_order_item_batch_id', '1066', 1066],
            'RMAHeaderId' => ['rma_header_id', '1067', 1067],
            'StatusHeader' => ['status_header', '168', 168],
            'StatusTag' => ['status_tag', 'v69', 'v69'],
            'Actioned' => ['actioned', 'True', true],
            'ActionedDate' => ['actioned_date', '2026-05-04T03:02:01.123', '2026-05-04 03:02:01.123'],
            'DespatchLocationId' => ['despatch_location_id', '00000072-0000-4000-8000-000000000072', '00000072-0000-4000-8000-000000000072'],
            'BatchInventoryId' => ['batch_inventory_id', '1073', 1073],
            'LastState' => ['last_state', 'v74', 'v74'],
            'BinrackOverride' => ['binrack_override', 'v75', 'v75'],
        ],
    ];

    /**
     * Every Linnworks column's store, by table: column => [data_type, character_maximum_length, numeric_precision,
     * numeric_scale, is_nullable], from the full Linnworks probe of 03/12/2026.
     */
    private const array EXPECTED_TYPES = [
        self::REFUNDS => [
            'header_actioned' => ['boolean', null, null, null, 'YES'],
            'pk_refund_row_id' => ['uuid', null, null, null, 'NO'],
            'fk_order_id' => ['uuid', null, null, null, 'NO'],
            'reason' => ['character varying', 255, null, null, 'YES'],
            'amount' => ['numeric', null, 16, 6, 'YES'],
            'fk_bank_id' => ['uuid', null, null, null, 'NO'],
            'fk_order_item_id' => ['uuid', null, null, null, 'YES'],
            'actioned' => ['boolean', null, null, null, 'NO'],
            'accounting_exported' => ['boolean', null, null, null, 'NO'],
            'create_date' => ['timestamp without time zone', null, null, null, 'NO'],
            'refund_reference' => ['character varying', 255, null, null, 'YES'],
            'cancellation_quantity' => ['integer', null, null, null, 'YES'],
            'fk_order_item_return_id' => ['uuid', null, null, null, 'YES'],
            'action_date' => ['timestamp without time zone', null, null, null, 'YES'],
            'refund_status' => ['character varying', 32, null, null, 'YES'],
            'channel_reason' => ['character varying', 64, null, null, 'YES'],
            'channel_reason_sec' => ['character varying', 64, null, null, 'YES'],
            'retry_count' => ['integer', null, null, null, 'NO'],
            'is_shipping_refund' => ['boolean', null, null, null, 'YES'],
            'is_additional_refund' => ['boolean', null, null, null, 'YES'],
            'is_channel_initiated' => ['boolean', null, null, null, 'NO'],
            'sub_status_tag' => ['character varying', 32, null, null, 'YES'],
            'fk_refund_header_id' => ['integer', null, null, null, 'YES'],
            'refunded_unit' => ['smallint', null, null, null, 'NO'],
            'internal' => ['boolean', null, null, null, 'YES'],
            'ignored_validation' => ['boolean', null, null, null, 'YES'],
            'reason_category' => ['character varying', 64, null, null, 'YES'],
            'insufficient_refund_tag' => ['character varying', 64, null, null, 'YES'],
            'insufficient_refund_note' => ['character varying', 255, null, null, 'YES'],
        ],
        self::HEADERS => [
            'pk_refund_header_id' => ['integer', null, null, null, 'NO'],
            'fk_order_id' => ['uuid', null, null, null, 'NO'],
            'created_date' => ['timestamp without time zone', null, null, null, 'NO'],
            'last_actioned_date' => ['timestamp without time zone', null, null, null, 'YES'],
            'num_order_id' => ['integer', null, null, null, 'NO'],
            'order_source' => ['character varying', 50, null, null, 'NO'],
            'order_sub_source' => ['character varying', 50, null, null, 'NO'],
            'status' => ['smallint', null, null, null, 'NO'],
            'sub_status' => ['character varying', 255, null, null, 'YES'],
            'external_reference' => ['character varying', 64, null, null, 'YES'],
            'actioned' => ['boolean', null, null, null, 'NO'],
            'amount' => ['numeric', null, 16, 6, 'YES'],
            'currency' => ['character', 3, null, null, 'YES'],
            'channel_initiated' => ['boolean', null, null, null, 'YES'],
        ],
        self::RETURNS => [
            'pk_return_id' => ['integer', null, null, null, 'NO'],
            'row_type' => ['character varying', 32, null, null, 'NO'],
            'return_reference' => ['character varying', 32, null, null, 'NO'],
            'fk_order_id' => ['uuid', null, null, null, 'NO'],
            'fk_order_item_row_id' => ['uuid', null, null, null, 'YES'],
            'channel_reason' => ['character varying', 64, null, null, 'YES'],
            'channel_reason_sec' => ['character varying', 64, null, null, 'YES'],
            'reason' => ['character varying', 255, null, null, 'NO'],
            'category' => ['character varying', 50, null, null, 'NO'],
            'return_qty' => ['integer', null, null, null, 'NO'],
            'fk_return_location_id' => ['uuid', null, null, null, 'YES'],
            'scrapped' => ['boolean', null, null, null, 'NO'],
            'scrap_qty' => ['integer', null, null, null, 'YES'],
            'last_date' => ['timestamp without time zone', null, null, null, 'NO'],
            'fk_new_order_id' => ['uuid', null, null, null, 'YES'],
            'fk_new_order_item_row_id' => ['uuid', null, null, null, 'YES'],
            'fk_new_stock_item_id' => ['uuid', null, null, null, 'YES'],
            'new_qty' => ['integer', null, null, null, 'YES'],
            'pending_refund_amount' => ['double precision', null, null, null, 'YES'],
            'additional_cost' => ['double precision', null, null, null, 'YES'],
            'fk_refund_row_id' => ['uuid', null, null, null, 'YES'],
            'return_date' => ['timestamp without time zone', null, null, null, 'NO'],
            'b_logical_delete' => ['boolean', null, null, null, 'NO'],
            'fk_order_item_batch_id' => ['integer', null, null, null, 'YES'],
            'rma_header_id' => ['integer', null, null, null, 'NO'],
            'status_header' => ['smallint', null, null, null, 'NO'],
            'status_tag' => ['character varying', 255, null, null, 'YES'],
            'actioned' => ['boolean', null, null, null, 'NO'],
            'actioned_date' => ['timestamp without time zone', null, null, null, 'YES'],
            'despatch_location_id' => ['uuid', null, null, null, 'YES'],
            'batch_inventory_id' => ['integer', null, null, null, 'YES'],
            'last_state' => ['character varying', 16, null, null, 'YES'],
            'binrack_override' => ['character varying', 64, null, null, 'YES'],
        ],
    ];

    /** @var list<string> */
    private array $scripts = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([self::HEADERS, self::REFUNDS, self::RETURNS] as $table) {
            DB::table($table)->delete();
        }
    }

    #[Test]
    public function it_stores_an_actioned_line_refund_against_its_stored_order_line(): void
    {
        $rowId = $this->storeOrderLine();
        $this->respondWith(refunds: [self::row(self::REFUNDS, ['fkOrderItemId' => $rowId, 'Amount' => '12.50'])]);

        $this->runWindowedSync();

        $this->assertSame([[$rowId, '12.500000']], $this->stored(self::REFUNDS, ['fk_order_item_id', 'amount']));
    }

    #[Test]
    public function it_stores_an_actioned_return_against_its_stored_order_line(): void
    {
        $rowId = $this->storeOrderLine();
        $this->respondWith(returns: [
            self::row(self::RETURNS, ['fkOrderItemRowId' => $rowId, 'ReturnQty' => '1', 'ScrapQty' => '0']),
        ]);

        $this->runWindowedSync();

        $this->assertSame([[$rowId, 1, 0]], $this->stored(self::RETURNS, ['fk_order_item_row_id', 'return_qty', 'scrap_qty']));
    }

    #[Test]
    public function running_twice_on_the_same_responses_leaves_the_same_rows_as_once(): void
    {
        $this->respondWith(
            headers: [self::row(self::HEADERS)],
            refunds: [self::row(self::REFUNDS)],
            returns: [self::row(self::RETURNS)],
        );

        $this->runWindowedSync();
        $once = \array_map(fn(string $table): array => $this->stored($table, self::columnsOf($table)), \array_keys(self::FULL));
        $this->runWindowedSync();
        $twice = \array_map(fn(string $table): array => $this->stored($table, self::columnsOf($table)), \array_keys(self::FULL));

        $this->assertSame([1, 1, 1], \array_map(\count(...), $once));
        $this->assertSame($once, $twice);
    }

    #[Test]
    public function it_stores_a_shipping_refund_with_no_order_line(): void
    {
        $this->respondWith(refunds: [self::row(self::REFUNDS, ['fkOrderItemId' => null, 'IsShippingRefund' => 'True'])]);

        $this->runWindowedSync();

        $this->assertSame([[null, true]], $this->stored(self::REFUNDS, ['fk_order_item_id', 'is_shipping_refund']));
    }

    #[Test]
    public function it_stores_a_refund_whose_order_is_not_stored(): void
    {
        $refund = self::row(self::REFUNDS);
        $this->assertFalse(DB::table('linnworks.orders')->where('linnworks_order_id', $refund['fkOrderId'])->exists());
        $this->respondWith(refunds: [$refund]);

        $this->runWindowedSync();

        $this->assertSame(
            [[$refund['pkRefundRowId'], $refund['fkOrderId']]],
            $this->stored(self::REFUNDS, ['pk_refund_row_id', 'fk_order_id']),
        );
    }

    #[Test]
    public function it_stores_an_unactioned_refund_row_with_its_actioned_flag_false(): void
    {
        $refund = self::row(self::REFUNDS, ['Actioned' => 'False', 'ActionDate' => null]);
        $this->respondWith(refunds: [$refund]);

        $this->runWindowedSync();

        $this->assertSame(
            [[$refund['pkRefundRowId'], false, null]],
            $this->stored(self::REFUNDS, ['pk_refund_row_id', 'actioned', 'action_date']),
        );
    }

    #[Test]
    public function it_stores_an_actioned_refund_row_under_an_unactioned_header_with_both_flags(): void
    {
        $refund = self::row(self::REFUNDS, ['Actioned' => 'True', 'HeaderActioned' => 'False']);
        $this->respondWith(refunds: [$refund]);

        $this->runWindowedSync();

        $this->assertSame(
            [[$refund['pkRefundRowId'], true, false]],
            $this->stored(self::REFUNDS, ['pk_refund_row_id', 'actioned', 'header_actioned']),
        );
    }

    #[Test]
    public function it_stores_a_refund_with_no_header_row_with_a_null_header_actioned_flag(): void
    {
        $refund = self::row(self::REFUNDS, ['HeaderActioned' => null]);
        $this->respondWith(refunds: [$refund]);

        $this->runWindowedSync();

        $this->assertSame([[$refund['pkRefundRowId'], null]], $this->stored(self::REFUNDS, ['pk_refund_row_id', 'header_actioned']));
    }

    #[Test]
    public function it_stores_an_exchange_return_with_its_exchange_order_and_refund_row(): void
    {
        $exchangeOrderId = (string) Str::uuid();
        $refundRowId = (string) Str::uuid();
        $this->respondWith(returns: [self::row(self::RETURNS, [
            'NewQty' => '1', 'fkNewOrderId' => $exchangeOrderId, 'fkRefundRowId' => $refundRowId,
        ])]);

        $this->runWindowedSync();

        $this->assertSame(
            [[1, $exchangeOrderId, $refundRowId]],
            $this->stored(self::RETURNS, ['new_qty', 'fk_new_order_id', 'fk_refund_row_id']),
        );
    }

    #[Test]
    public function it_stores_an_unactioned_logically_deleted_return_with_both_flags(): void
    {
        $return = self::row(self::RETURNS, ['Actioned' => 'False', 'ActionedDate' => null, 'bLogicalDelete' => 'True']);
        $this->respondWith(returns: [$return]);

        $this->runWindowedSync();

        $this->assertSame(
            [[(int) $return['pkReturnId'], false, true]],
            $this->stored(self::RETURNS, ['pk_return_id', 'actioned', 'b_logical_delete']),
        );
    }

    #[Test]
    public function it_stores_a_refund_row_with_its_order_item_return_id(): void
    {
        $orderItemReturnId = (string) Str::uuid();
        $this->respondWith(refunds: [self::row(self::REFUNDS, ['fkOrderItemReturnId' => $orderItemReturnId])]);

        $this->runWindowedSync();

        $this->assertSame([[$orderItemReturnId]], $this->stored(self::REFUNDS, ['fk_order_item_return_id']));
    }

    #[Test]
    public function the_windowed_sync_matches_each_table_on_its_own_dates(): void
    {
        $this->respondWith();

        SyncLinnworksRefundsReturnsJob::dispatch(new DateRange(
            new DateTimeImmutable('2026-10-01 00:00:00'),
            new DateTimeImmutable('2026-10-15 12:00:00'),
        ));

        $this->assertCount(3, $this->scripts);
        [$headerScript, $refundScript, $returnScript] = $this->scripts;
        $this->assertStringContainsString(
            "WHERE (orh.CreatedDate >= '2026-10-01 00:00:00' AND orh.CreatedDate < '2026-10-15 12:00:00')"
            . " OR (orh.LastActionedDate >= '2026-10-01 00:00:00' AND orh.LastActionedDate < '2026-10-15 12:00:00')",
            $headerScript,
        );
        $this->assertStringContainsString(
            "WHERE (orf.CreateDate >= '2026-10-01 00:00:00' AND orf.CreateDate < '2026-10-15 12:00:00')"
            . " OR (orf.ActionDate >= '2026-10-01 00:00:00' AND orf.ActionDate < '2026-10-15 12:00:00')",
            $refundScript,
        );
        $this->assertStringContainsString(
            "WHERE orr.LastDate >= '2026-10-01 00:00:00' AND orr.LastDate < '2026-10-15 12:00:00'",
            $returnScript,
        );
    }

    #[Test]
    public function the_full_sync_queries_have_no_where_clause(): void
    {
        $this->respondWith();

        SyncLinnworksRefundsReturnsJob::dispatch();

        $this->assertCount(3, $this->scripts);
        [$headerScript, $refundScript, $returnScript] = $this->scripts;
        $this->assertStringContainsString('FROM [Order].[Order_Refund_Header] AS orh', $headerScript);
        $this->assertStringContainsString('FROM [Order_Refund] AS orf', $refundScript);
        $this->assertStringContainsString('FROM [Order].[OrderReturn] AS orr', $returnScript);
        foreach ($this->scripts as $script) {
            $this->assertDoesNotMatchRegularExpression('/\bWHERE\b/i', $script);
        }
    }

    #[Test]
    public function the_full_sync_deletes_stored_rows_absent_from_its_result(): void
    {
        $this->storeOneOfEach();
        $kept = [self::row(self::HEADERS), self::row(self::REFUNDS), self::row(self::RETURNS)];
        $this->respondWith(headers: [$kept[0]], refunds: [$kept[1]], returns: [$kept[2]]);

        $this->runFullSync();

        $this->assertSame([[(int) $kept[0]['pkRefundHeaderId']]], $this->stored(self::HEADERS, ['pk_refund_header_id']));
        $this->assertSame([[$kept[1]['pkRefundRowId']]], $this->stored(self::REFUNDS, ['pk_refund_row_id']));
        $this->assertSame([[(int) $kept[2]['pkReturnId']]], $this->stored(self::RETURNS, ['pk_return_id']));
    }

    #[Test]
    public function a_full_sync_with_empty_responses_deletes_nothing(): void
    {
        $this->storeOneOfEach();
        $this->respondWith();

        $this->runFullSync();

        $this->assertSame([1, 1, 1], $this->counts());
    }

    #[Test]
    #[TestWith([self::HEADERS])]
    #[TestWith([self::REFUNDS])]
    #[TestWith([self::RETURNS])]
    public function a_full_sync_whose_query_fails_deletes_nothing_from_that_table(string $failing): void
    {
        $this->storeOneOfEach();
        $this->respondWith(
            headers: [self::row(self::HEADERS)],
            refunds: [self::row(self::REFUNDS)],
            returns: [self::row(self::RETURNS)],
            failing: $failing,
        );

        $this->assertFullSyncFails();

        $this->assertSame(1, DB::table($failing)->count());
    }

    #[Test]
    #[TestWith([self::HEADERS])]
    #[TestWith([self::REFUNDS])]
    #[TestWith([self::RETURNS])]
    public function a_full_sync_whose_result_is_truncated_deletes_nothing_from_that_table(string $truncated): void
    {
        $this->storeOneOfEach();
        $this->respondWith(
            headers: [self::row(self::HEADERS)],
            refunds: [self::row(self::REFUNDS)],
            returns: [self::row(self::RETURNS)],
            truncated: $truncated,
        );

        $this->assertFullSyncFails();

        $this->assertSame(1, DB::table($truncated)->count());
    }

    #[Test]
    public function the_windowed_sync_deletes_no_row_absent_from_its_result(): void
    {
        $this->storeOneOfEach();
        $this->respondWith(
            headers: [self::row(self::HEADERS)],
            refunds: [self::row(self::REFUNDS)],
            returns: [self::row(self::RETURNS)],
        );

        $this->runWindowedSync();

        $this->assertSame([2, 2, 2], $this->counts());
    }

    #[Test]
    public function each_linnworks_column_is_stored_in_the_type_its_probe_gives(): void
    {
        foreach (self::EXPECTED_TYPES as $table => $expected) {
            [$schema, $name] = \explode('.', $table);
            $actual = DB::table('information_schema.columns')
                ->where('table_schema', $schema)
                ->where('table_name', $name)
                ->whereIn('column_name', \array_keys($expected))
                ->get(['column_name', 'data_type', 'character_maximum_length', 'numeric_precision', 'numeric_scale', 'is_nullable'])
                ->mapWithKeys(static fn(object $c): array => [(string) $c->column_name => [
                    $c->data_type,
                    $c->character_maximum_length === null ? null : (int) $c->character_maximum_length,
                    $c->data_type === 'numeric' ? (int) $c->numeric_precision : null,
                    $c->data_type === 'numeric' ? (int) $c->numeric_scale : null,
                    $c->is_nullable,
                ]])
                ->all();

            \ksort($expected);
            \ksort($actual);
            $this->assertSame($expected, $actual, $table);
        }
    }

    #[Test]
    public function it_stores_every_linnworks_column_value(): void
    {
        $faked = static fn(string $table): array => \array_map(static fn(array $c): string => $c[1], self::FULL[$table]);
        $this->respondWith(headers: [$faked(self::HEADERS)], refunds: [$faked(self::REFUNDS)], returns: [$faked(self::RETURNS)]);

        $this->runWindowedSync();

        foreach (self::FULL as $table => $columns) {
            $expected = \array_combine(\array_column($columns, 0), \array_column($columns, 2));
            $actual = (array) DB::table($table)->sole(\array_keys($expected));
            $this->assertSame($expected, $actual, $table);
        }
    }

    private function runWindowedSync(): void
    {
        $this->app->call([new SyncLinnworksRefundsReturnsJob(new DateRange(
            new DateTimeImmutable('2026-11-01 00:00:00'),
            new DateTimeImmutable('2026-11-08 00:00:00'),
        )), 'handle']);
    }

    private function runFullSync(): void
    {
        $this->app->call([new SyncLinnworksRefundsReturnsJob(), 'handle']);
    }

    private function assertFullSyncFails(): void
    {
        try {
            $this->runFullSync();
            $this->fail('The full sync should fail.');
        } catch (InvalidApiResponseException) {
            // the stored rows the caller checks must survive the failure
        }
    }

    private function storeOneOfEach(): void
    {
        $this->respondWith(
            headers: [self::row(self::HEADERS)],
            refunds: [self::row(self::REFUNDS)],
            returns: [self::row(self::RETURNS)],
        );
        $this->runWindowedSync();
        $this->assertSame([1, 1, 1], $this->counts());
    }

    /**
     * @return list<int>
     */
    private function counts(): array
    {
        return \array_map(static fn(string $table): int => DB::table($table)->count(), [self::HEADERS, self::REFUNDS, self::RETURNS]);
    }

    /**
     * @param list<array<string, string|null>> $headers
     * @param list<array<string, string|null>> $refunds
     * @param list<array<string, string|null>> $returns
     */
    private function respondWith(
        array $headers = [],
        array $refunds = [],
        array $returns = [],
        ?string $failing = null,
        ?string $truncated = null,
    ): void {
        $this->scripts = [];
        $transport = Mockery::mock(LinnworksTransportInterface::class);
        $this->app->instance(OrderDashboardsClientInterface::class, new OrderDashboardsClient(new DashboardsClient($transport)));
        $byTable = [self::HEADERS => $headers, self::REFUNDS => $refunds, self::RETURNS => $returns];

        $transport->allows('post')->andReturnUsing(function (string $endpoint, array $data) use ($byTable, $failing, $truncated): Response {
            $script = (string) $data['Script'];
            $this->scripts[] = $script;
            $table = self::tableOf($script);
            $rows = $byTable[$table];

            return new Response(new Psr7Response(200, ['Content-Type' => 'application/json'], \json_encode([
                'IsError' => $table === $failing,
                'TotalResults' => \count($rows) + ($table === $truncated ? 1 : 0),
                'Columns' => [],
                'Results' => $rows,
            ], \JSON_THROW_ON_ERROR)));
        });
    }

    private static function tableOf(string $script): string
    {
        return match (true) {
            \str_contains($script, 'FROM [Order].[Order_Refund_Header]') => self::HEADERS,
            \str_contains($script, 'FROM [Order_Refund]') => self::REFUNDS,
            default => self::RETURNS,
        };
    }

    /**
     * A faked Linnworks row holding a value in every column, with a fresh key and order id.
     *
     * @param array<string, string|null> $overrides
     *
     * @return array<string, string|null>
     */
    private static function row(string $table, array $overrides = []): array
    {
        $key = self::KEYS[$table][0];
        $orderKey = $table === self::RETURNS ? 'fkOrderID' : 'fkOrderId';

        return \array_replace(
            \array_map(static fn(array $c): string => $c[1], self::FULL[$table]),
            [
                $key => $table === self::REFUNDS ? (string) Str::uuid() : (string) \random_int(1, 2_000_000_000),
                $orderKey => (string) Str::uuid(),
            ],
            $overrides,
        );
    }

    /**
     * @return list<string> every stored column but updated_at
     */
    private static function columnsOf(string $table): array
    {
        return ['id', ...\array_column(self::FULL[$table], 0), 'created_at'];
    }

    /**
     * @param list<string> $columns
     *
     * @return list<list<mixed>>
     */
    private function stored(string $table, array $columns): array
    {
        return DB::table($table)
            ->orderBy($columns[0])
            ->get($columns)
            ->map(static fn(object $row): array => \array_values((array) $row))
            ->values()
            ->all();
    }

    private function storeOrderLine(): string
    {
        $orderId = (string) Str::uuid();
        $rowId = (string) Str::uuid();
        $at = '2026-11-01 10:00:00+00';

        DB::table('linnworks.orders')->insert([
            'id' => (string) Str::uuid(), 'linnworks_order_id' => $orderId, 'num_order_id' => \random_int(1_000_000, 2_000_000_000),
            'processed' => true, 'last_updated' => $at, 'reference_num' => 'R' . \mb_substr($orderId, 0, 8),
            'external_reference_num' => '', 'secondary_reference' => null, 'status' => 1, 'is_cancelled' => false,
            'source' => 'SHOPWIRED', 'sub_source' => '', 'fulfilment_location_id' => (string) Str::uuid(), 'folder_names' => '[]',
            'total_charge' => '10.00', 'subtotal' => '10.00', 'tax' => '0.00', 'payment_method' => 'card',
            'payment_method_id' => (string) Str::uuid(), 'currency' => 'GBP', 'postal_service_name' => '', 'vendor' => '',
            'postage_cost' => '0.00', 'postage_cost_ex_tax' => '0.00', 'tracking_number' => '', 'channel_buyer_name' => '',
            'ship_email' => '', 'ship_full_name' => '', 'ship_company' => '', 'ship_address1' => '', 'ship_address2' => '',
            'ship_address3' => '', 'ship_town' => '', 'ship_postcode' => '', 'ship_country' => '', 'bill_full_name' => '',
            'bill_company' => '', 'bill_address1' => '', 'bill_address2' => '', 'bill_address3' => '', 'bill_town' => '',
            'bill_postcode' => '', 'bill_country' => '', 'created_at' => $at, 'updated_at' => $at,
        ]);
        DB::table('linnworks.order_items')->insert([
            'id' => (string) Str::uuid(), 'linnworks_order_id' => $orderId, 'row_id' => $rowId, 'parent_item_id' => null,
            'stock_item_id' => (string) Str::uuid(), 'item_number' => 'N', 'sku' => 'SKU-' . \mb_substr($rowId, 0, 8),
            'item_source' => 'x', 'title' => 't', 'category_id' => (string) Str::uuid(), 'quantity' => 1,
            'price_per_unit' => '12.5000', 'unit_cost' => '0', 'despatch_stock_unit_cost' => '0', 'discount' => '0',
            'tax_rate' => '0', 'cost' => '0', 'cost_inc_tax' => '0', 'sales_tax' => '0', 'tax_cost_inclusive' => false,
            'discount_value' => '0', 'weight' => '0', 'channel_sku' => '', 'channel_title' => '',
            'batch_number_scan_required' => false, 'serial_number_scan_required' => false, 'is_service' => false,
            'is_unlinked' => false, 'added_date' => $at, 'created_at' => $at, 'updated_at' => $at,
        ]);

        return $rowId;
    }
}
