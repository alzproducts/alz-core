<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Linnworks\UseCases\SyncOrderRefundsAndReturnsUseCase;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksRefundsReturnsJob;
use App\Infrastructure\Linnworks\Clients\DashboardsClient;
use App\Infrastructure\Linnworks\Clients\OrderDashboardsClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Queries\OrderRefundsQuery;
use App\Infrastructure\Linnworks\Queries\OrderReturnsQuery;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderRefundRepository;
use App\Infrastructure\Linnworks\Repositories\EloquentOrderReturnRepository;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(SyncOrderRefundsAndReturnsUseCase::class)]
#[CoversClass(EloquentOrderRefundRepository::class)]
#[CoversClass(EloquentOrderReturnRepository::class)]
#[CoversClass(OrderRefundsQuery::class)]
#[CoversClass(OrderReturnsQuery::class)]
final class SyncLinnworksRefundsReturnsTest extends TestCase
{
    use DatabaseTransactions;

    private const string REFUNDS = 'linnworks.order_refunds';

    private const string RETURNS = 'linnworks.order_returns';

    private LinnworksTransportInterface&MockInterface $transport;

    /** @var list<string> */
    private array $scripts = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->transport = Mockery::mock(LinnworksTransportInterface::class);
        $this->app->instance(
            OrderDashboardsClientInterface::class,
            new OrderDashboardsClient(new DashboardsClient($this->transport)),
        );
        DB::table(self::REFUNDS)->delete();
        DB::table(self::RETURNS)->delete();
    }

    #[Test]
    public function it_stores_an_actioned_line_refund_against_its_stored_order_line(): void
    {
        $rowId = $this->storeOrderLine();
        $this->respondWith(refunds: [self::refundRow(['fkOrderItemId' => $rowId, 'Amount' => '12.50'])]);

        $this->runWindowedSync();

        $this->assertSame([[$rowId, '12.5000']], $this->stored(self::REFUNDS, ['order_item_row_id', 'amount']));
    }

    #[Test]
    public function it_stores_an_actioned_return_against_its_stored_order_line(): void
    {
        $rowId = $this->storeOrderLine();
        $this->respondWith(returns: [self::returnRow(['fkOrderItemRowId' => $rowId, 'ReturnQty' => '1', 'ScrapQty' => '0'])]);

        $this->runWindowedSync();

        $this->assertSame(
            [[$rowId, 1, 0]],
            $this->stored(self::RETURNS, ['order_item_row_id', 'return_quantity', 'scrap_quantity']),
        );
    }

    #[Test]
    public function running_twice_on_the_same_responses_leaves_the_same_rows_as_once(): void
    {
        $this->respondWith(refunds: [self::refundRow()], returns: [self::returnRow()]);
        $refundColumns = ['id', 'linnworks_refund_row_id', 'amount', 'create_date', 'action_date', 'created_at'];
        $returnColumns = ['id', 'linnworks_return_id', 'return_quantity', 'return_date', 'last_date', 'created_at'];

        $this->runWindowedSync();
        $refunds = $this->stored(self::REFUNDS, $refundColumns);
        $returns = $this->stored(self::RETURNS, $returnColumns);
        $this->runWindowedSync();

        $this->assertCount(1, $refunds);
        $this->assertCount(1, $returns);
        $this->assertSame($refunds, $this->stored(self::REFUNDS, $refundColumns));
        $this->assertSame($returns, $this->stored(self::RETURNS, $returnColumns));
    }

    #[Test]
    public function it_stores_a_shipping_refund_with_no_order_line(): void
    {
        $this->respondWith(refunds: [self::refundRow(['fkOrderItemId' => null, 'IsShippingRefund' => 'True'])]);

        $this->runWindowedSync();

        $this->assertSame([[null, true]], $this->stored(self::REFUNDS, ['order_item_row_id', 'is_shipping_refund']));
    }

    #[Test]
    public function it_stores_a_refund_whose_order_is_not_stored(): void
    {
        $refund = self::refundRow();
        $this->assertFalse(DB::table('linnworks.orders')->where('linnworks_order_id', $refund['fkOrderId'])->exists());
        $this->respondWith(refunds: [$refund]);

        $this->runWindowedSync();

        $this->assertSame(
            [[$refund['pkRefundRowId'], $refund['fkOrderId']]],
            $this->stored(self::REFUNDS, ['linnworks_refund_row_id', 'linnworks_order_id']),
        );
    }

    #[Test]
    public function it_stores_an_unactioned_refund_row_with_its_actioned_flag_false(): void
    {
        $refund = self::refundRow(['Actioned' => 'False', 'ActionDate' => null]);
        $this->respondWith(refunds: [$refund]);

        $this->runWindowedSync();

        $this->assertSame(
            [[$refund['pkRefundRowId'], false, null]],
            $this->stored(self::REFUNDS, ['linnworks_refund_row_id', 'is_actioned', 'action_date']),
        );
    }

    #[Test]
    public function it_stores_an_actioned_refund_row_under_an_unactioned_header_with_both_flags(): void
    {
        $refund = self::refundRow(['Actioned' => 'True', 'HeaderActioned' => 'False']);
        $this->respondWith(refunds: [$refund]);

        $this->runWindowedSync();

        $this->assertSame(
            [[$refund['pkRefundRowId'], true, false]],
            $this->stored(self::REFUNDS, ['linnworks_refund_row_id', 'is_actioned', 'is_header_actioned']),
        );
    }

    #[Test]
    public function it_stores_an_exchange_return_with_its_exchange_order_and_refund_row(): void
    {
        $exchangeOrderId = (string) Str::uuid();
        $refundRowId = (string) Str::uuid();
        $this->respondWith(returns: [self::returnRow([
            'NewQty' => '1', 'fkNewOrderId' => $exchangeOrderId, 'fkRefundRowId' => $refundRowId,
        ])]);

        $this->runWindowedSync();

        $this->assertSame(
            [[1, $exchangeOrderId, $refundRowId]],
            $this->stored(self::RETURNS, ['exchange_quantity', 'exchange_linnworks_order_id', 'linnworks_refund_row_id']),
        );
    }

    #[Test]
    public function it_stores_an_unactioned_logically_deleted_return_with_both_flags(): void
    {
        $return = self::returnRow(['Actioned' => 'False', 'ActionedDate' => null, 'bLogicalDelete' => 'True']);
        $this->respondWith(returns: [$return]);

        $this->runWindowedSync();

        $this->assertSame(
            [[(int) $return['pkReturnId'], false, true]],
            $this->stored(self::RETURNS, ['linnworks_return_id', 'is_actioned', 'is_logically_deleted']),
        );
    }

    #[Test]
    public function it_stores_a_refund_row_with_its_order_item_return_id(): void
    {
        $orderItemReturnId = (string) Str::uuid();
        $this->respondWith(refunds: [self::refundRow(['fkOrderItemReturnId' => $orderItemReturnId])]);

        $this->runWindowedSync();

        $this->assertSame([[$orderItemReturnId]], $this->stored(self::REFUNDS, ['order_item_return_id']));
    }

    #[Test]
    public function the_windowed_sync_matches_refunds_on_create_or_action_date_and_returns_on_last_date(): void
    {
        $this->respondWith();

        SyncLinnworksRefundsReturnsJob::dispatch(
            new DateTimeImmutable('2026-10-01 00:00:00'),
            new DateTimeImmutable('2026-10-15 12:00:00'),
        );

        $this->assertCount(2, $this->scripts);
        [$refundScript, $returnScript] = $this->scripts;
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

        $this->assertCount(2, $this->scripts);
        [$refundScript, $returnScript] = $this->scripts;
        $this->assertStringContainsString('[Order_Refund]', $refundScript);
        $this->assertStringContainsString('[Order].[OrderReturn]', $returnScript);
        $this->assertDoesNotMatchRegularExpression('/\bWHERE\b/i', $refundScript);
        $this->assertDoesNotMatchRegularExpression('/\bWHERE\b/i', $returnScript);
    }

    #[Test]
    public function the_full_sync_deletes_stored_rows_absent_from_its_result(): void
    {
        $this->respondWith(refunds: [self::refundRow()], returns: [self::returnRow()]);
        $this->runWindowedSync();
        $kept = [self::refundRow(), self::returnRow()];
        $this->respondWith(refunds: [$kept[0]], returns: [$kept[1]]);

        $this->runFullSync();

        $this->assertSame([[$kept[0]['pkRefundRowId']]], $this->stored(self::REFUNDS, ['linnworks_refund_row_id']));
        $this->assertSame([[(int) $kept[1]['pkReturnId']]], $this->stored(self::RETURNS, ['linnworks_return_id']));
    }

    #[Test]
    public function a_full_sync_with_empty_responses_deletes_nothing(): void
    {
        $this->respondWith(refunds: [self::refundRow()], returns: [self::returnRow()]);
        $this->runWindowedSync();
        $this->respondWith();

        $this->runFullSync();

        $this->assertCount(1, $this->stored(self::REFUNDS, ['id']));
        $this->assertCount(1, $this->stored(self::RETURNS, ['id']));
    }

    #[Test]
    public function a_full_sync_whose_refund_query_fails_deletes_nothing(): void
    {
        $this->respondWith(refunds: [self::refundRow()], returns: [self::returnRow()]);
        $this->runWindowedSync();
        $this->respondWith(returns: [self::returnRow()], refundsFail: true);

        try {
            $this->runFullSync();
            $this->fail('The full sync should fail when its refund query fails.');
        } catch (InvalidApiResponseException) {
            // the stored rows below must survive the failure
        }

        $this->assertCount(1, $this->stored(self::REFUNDS, ['id']));
        $this->assertCount(1, $this->stored(self::RETURNS, ['id']));
    }

    #[Test]
    public function the_windowed_sync_deletes_no_row_absent_from_its_result(): void
    {
        $this->respondWith(refunds: [self::refundRow()], returns: [self::returnRow()]);
        $this->runWindowedSync();
        $this->respondWith(refunds: [self::refundRow()], returns: [self::returnRow()]);

        $this->runWindowedSync();

        $this->assertCount(2, $this->stored(self::REFUNDS, ['id']));
        $this->assertCount(2, $this->stored(self::RETURNS, ['id']));
    }

    #[Test]
    public function the_linnworks_ids_are_stored_in_their_linnworks_types(): void
    {
        $types = DB::table('information_schema.columns')
            ->where('table_schema', 'linnworks')
            ->whereIn('table_name', ['order_refunds', 'order_returns'])
            ->get(['table_name', 'column_name', 'data_type'])
            ->mapWithKeys(static fn(object $c): array => ["{$c->table_name}.{$c->column_name}" => $c->data_type])
            ->all();

        $expected = [
            'order_refunds.linnworks_refund_row_id' => 'uuid',
            'order_refunds.linnworks_order_id' => 'uuid',
            'order_refunds.order_item_row_id' => 'uuid',
            'order_refunds.order_item_return_id' => 'uuid',
            'order_refunds.linnworks_refund_header_id' => 'integer',
            'order_returns.linnworks_order_id' => 'uuid',
            'order_returns.order_item_row_id' => 'uuid',
            'order_returns.exchange_linnworks_order_id' => 'uuid',
            'order_returns.linnworks_refund_row_id' => 'uuid',
            'order_returns.linnworks_return_id' => 'integer',
        ];
        $actual = \array_map(static fn(string $column): ?string => $types[$column] ?? null, \array_keys($expected));
        $this->assertSame(\array_values($expected), $actual);
    }

    #[Test]
    public function neither_query_names_a_personal_or_free_text_column(): void
    {
        $from = new DateTimeImmutable('2026-10-01');
        $to = new DateTimeImmutable('2026-10-08');

        foreach ([new OrderRefundsQuery($from, $to), new OrderReturnsQuery($from, $to)] as $query) {
            foreach (['Reason', 'Category', 'ReturnReference', 'cFullName', 'cEmailAddress'] as $column) {
                $this->assertDoesNotMatchRegularExpression("/\\b{$column}\\b/i", $query->buildSql());
            }
        }
    }

    private function runWindowedSync(): void
    {
        $this->app->call([new SyncLinnworksRefundsReturnsJob(
            new DateTimeImmutable('2026-11-01 00:00:00'),
            new DateTimeImmutable('2026-11-08 00:00:00'),
        ), 'handle']);
    }

    private function runFullSync(): void
    {
        $this->app->call([new SyncLinnworksRefundsReturnsJob(), 'handle']);
    }

    /**
     * @param list<array<string, string|null>> $refunds
     * @param list<array<string, string|null>> $returns
     */
    private function respondWith(array $refunds = [], array $returns = [], bool $refundsFail = false): void
    {
        $this->transport = Mockery::mock(LinnworksTransportInterface::class);
        $this->app->instance(
            OrderDashboardsClientInterface::class,
            new OrderDashboardsClient(new DashboardsClient($this->transport)),
        );
        $this->transport->allows('post')->andReturnUsing(
            function (string $endpoint, array $data) use ($refunds, $returns, $refundsFail): Response {
                $script = (string) $data['Script'];
                $this->scripts[] = $script;
                $isRefund = \str_contains($script, '[Order_Refund]');
                $rows = $isRefund ? $refunds : $returns;

                return new Response(new Psr7Response(200, ['Content-Type' => 'application/json'], \json_encode([
                    'IsError' => $isRefund && $refundsFail, 'TotalResults' => \count($rows), 'Columns' => [], 'Results' => $rows,
                ], \JSON_THROW_ON_ERROR)));
            },
        );
    }

    /**
     * @param array<string, string|null> $overrides
     *
     * @return array<string, string|null>
     */
    private static function refundRow(array $overrides = []): array
    {
        return \array_replace([
            'pkRefundRowId' => (string) Str::uuid(),
            'fkRefundHeaderId' => (string) \random_int(1, 2_000_000_000),
            'fkOrderId' => (string) Str::uuid(),
            'fkOrderItemId' => (string) Str::uuid(),
            'fkOrderItemReturnId' => null,
            'Amount' => '5.0000',
            'CreateDate' => '2026-11-02T10:00:00',
            'ActionDate' => '2026-11-03T10:00:00',
            'RefundStatus' => '1',
            'CancellationQuantity' => '0',
            'IsShippingRefund' => 'False',
            'IsAdditionalRefund' => 'False',
            'Actioned' => 'True',
            'HeaderActioned' => 'True',
        ], $overrides);
    }

    /**
     * @param array<string, string|null> $overrides
     *
     * @return array<string, string|null>
     */
    private static function returnRow(array $overrides = []): array
    {
        return \array_replace([
            'pkReturnId' => (string) \random_int(1, 2_000_000_000),
            'fkOrderId' => (string) Str::uuid(),
            'fkOrderItemRowId' => (string) Str::uuid(),
            'ReturnQty' => '1',
            'Scrapped' => 'False',
            'ScrapQty' => '0',
            'NewQty' => '0',
            'fkNewOrderId' => null,
            'fkRefundRowId' => null,
            'Actioned' => 'True',
            'ActionedDate' => '2026-11-04T09:00:00',
            'ReturnDate' => '2026-11-02T09:00:00',
            'LastDate' => '2026-11-04T09:00:00',
            'bLogicalDelete' => 'False',
        ], $overrides);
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
