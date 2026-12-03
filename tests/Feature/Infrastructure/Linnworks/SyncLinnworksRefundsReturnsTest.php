<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Linnworks;

use App\Application\Contracts\Linnworks\OrderDashboardsClientInterface;
use App\Application\Linnworks\UseCases\SyncOrderRefundsAndReturnsUseCase;
use App\Infrastructure\Jobs\Linnworks\SyncLinnworksRefundsReturnsJob;
use App\Infrastructure\Linnworks\Clients\DashboardsClient;
use App\Infrastructure\Linnworks\Clients\OrderDashboardsClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Queries\ActionedOrderRefundsQuery;
use App\Infrastructure\Linnworks\Queries\ActionedOrderReturnsQuery;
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
#[CoversClass(ActionedOrderRefundsQuery::class)]
#[CoversClass(ActionedOrderReturnsQuery::class)]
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

        $this->runSync();

        $this->assertSame([[$rowId, '12.5000']], $this->stored(self::REFUNDS, ['order_item_row_id', 'amount']));
    }

    #[Test]
    public function it_stores_an_actioned_return_against_its_stored_order_line(): void
    {
        $rowId = $this->storeOrderLine();
        $this->respondWith(returns: [self::returnRow(['fkOrderItemRowId' => $rowId, 'ReturnQty' => '1', 'ScrapQty' => '0'])]);

        $this->runSync();

        $this->assertSame(
            [[$rowId, 1, 0]],
            $this->stored(self::RETURNS, ['order_item_row_id', 'return_quantity', 'scrap_quantity']),
        );
    }

    #[Test]
    public function running_twice_on_the_same_responses_leaves_the_same_rows_as_once(): void
    {
        $this->respondWith(refunds: [self::refundRow()], returns: [self::returnRow()]);

        $this->runSync();
        $refunds = $this->stored(self::REFUNDS, ['id', 'linnworks_refund_row_id', 'amount', 'action_date', 'created_at']);
        $returns = $this->stored(self::RETURNS, ['id', 'linnworks_return_id', 'return_quantity', 'actioned_date', 'created_at']);
        $this->runSync();

        $this->assertCount(1, $refunds);
        $this->assertCount(1, $returns);
        $this->assertSame($refunds, $this->stored(self::REFUNDS, ['id', 'linnworks_refund_row_id', 'amount', 'action_date', 'created_at']));
        $this->assertSame($returns, $this->stored(self::RETURNS, ['id', 'linnworks_return_id', 'return_quantity', 'actioned_date', 'created_at']));
    }

    #[Test]
    public function it_stores_a_shipping_refund_with_no_order_line(): void
    {
        $this->respondWith(refunds: [self::refundRow(['fkOrderItemId' => null, 'IsShippingRefund' => 'True'])]);

        $this->runSync();

        $this->assertSame([[null, true]], $this->stored(self::REFUNDS, ['order_item_row_id', 'is_shipping_refund']));
    }

    #[Test]
    public function it_stores_a_refund_whose_order_is_not_stored(): void
    {
        $refund = self::refundRow();
        $this->assertFalse(DB::table('linnworks.orders')->where('linnworks_order_id', $refund['fkOrderId'])->exists());
        $this->respondWith(refunds: [$refund]);

        $this->runSync();

        $this->assertSame(
            [[$refund['pkRefundRowId'], $refund['fkOrderId']]],
            $this->stored(self::REFUNDS, ['linnworks_refund_row_id', 'linnworks_order_id']),
        );
    }

    #[Test]
    public function it_stores_no_refund_row_that_is_not_actioned(): void
    {
        $kept = self::refundRow();
        $this->respondWith(refunds: [$kept, self::refundRow(['Actioned' => 'False'])]);

        $this->runSync();

        $this->assertSame([[$kept['pkRefundRowId']]], $this->stored(self::REFUNDS, ['linnworks_refund_row_id']));
    }

    #[Test]
    public function it_stores_no_actioned_refund_row_under_an_unactioned_header(): void
    {
        $kept = self::refundRow();
        $this->respondWith(refunds: [$kept, self::refundRow(['Actioned' => 'True', 'HeaderActioned' => 'False'])]);

        $this->runSync();

        $this->assertSame([[$kept['pkRefundRowId']]], $this->stored(self::REFUNDS, ['linnworks_refund_row_id']));
    }

    #[Test]
    public function it_stores_an_exchange_return_with_its_exchange_order_and_refund_row(): void
    {
        $exchangeOrderId = (string) Str::uuid();
        $refundRowId = (string) Str::uuid();
        $this->respondWith(returns: [self::returnRow([
            'NewQty' => '1', 'fkNewOrderId' => $exchangeOrderId, 'fkRefundRowId' => $refundRowId,
        ])]);

        $this->runSync();

        $this->assertSame(
            [[1, $exchangeOrderId, $refundRowId]],
            $this->stored(self::RETURNS, ['exchange_quantity', 'exchange_linnworks_order_id', 'linnworks_refund_row_id']),
        );
    }

    #[Test]
    public function dispatching_with_a_date_range_windows_both_queries_on_their_action_date(): void
    {
        $this->respondWith();

        SyncLinnworksRefundsReturnsJob::dispatch(
            new DateTimeImmutable('2026-10-01 00:00:00'),
            new DateTimeImmutable('2026-10-15 12:00:00'),
        );

        $this->assertCount(2, $this->scripts);
        [$refundScript, $returnScript] = $this->scripts;
        $this->assertStringContainsString(
            "orf.ActionDate >= '2026-10-01 00:00:00' AND orf.ActionDate < '2026-10-15 12:00:00'",
            $refundScript,
        );
        $this->assertStringContainsString(
            "orr.ActionedDate >= '2026-10-01 00:00:00' AND orr.ActionedDate < '2026-10-15 12:00:00'",
            $returnScript,
        );
    }

    #[Test]
    public function a_long_range_is_queried_in_consecutive_windows_that_cover_it_exactly(): void
    {
        $this->respondWith();

        $this->runSync(new DateTimeImmutable('2026-01-01 00:00:00'), new DateTimeImmutable('2026-03-12 00:00:00'));

        $windows = \array_values(\array_filter(\array_map(
            static fn(string $sql): ?string => \preg_match("/orf\\.ActionDate >= '([^']+)' AND orf\\.ActionDate < '([^']+)'/", $sql, $m) === 1
                ? "{$m[1]} {$m[2]}"
                : null,
            $this->scripts,
        )));
        $this->assertSame([
            '2026-01-01 00:00:00 2026-01-31 00:00:00',
            '2026-01-31 00:00:00 2026-03-02 00:00:00',
            '2026-03-02 00:00:00 2026-03-12 00:00:00',
        ], $windows);
    }

    #[Test]
    public function neither_query_names_a_personal_or_free_text_column(): void
    {
        $from = new DateTimeImmutable('2026-10-01');
        $to = new DateTimeImmutable('2026-10-08');

        foreach ([new ActionedOrderRefundsQuery($from, $to), new ActionedOrderReturnsQuery($from, $to)] as $query) {
            foreach (['Reason', 'Category', 'ReturnReference', 'cFullName', 'cEmailAddress'] as $column) {
                $this->assertDoesNotMatchRegularExpression("/\\b{$column}\\b/i", $query->buildSql());
            }
        }
    }

    private function runSync(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): void
    {
        $this->app->call([new SyncLinnworksRefundsReturnsJob(
            $from ?? new DateTimeImmutable('2026-11-01 00:00:00'),
            $to ?? new DateTimeImmutable('2026-11-08 00:00:00'),
        ), 'handle']);
    }

    /**
     * @param list<array<string, string|null>> $refunds
     * @param list<array<string, string|null>> $returns
     */
    private function respondWith(array $refunds = [], array $returns = []): void
    {
        $this->transport->allows('post')->andReturnUsing(function (string $endpoint, array $data) use ($refunds, $returns): Response {
            $script = (string) $data['Script'];
            $this->scripts[] = $script;
            $rows = \str_contains($script, '[Order_Refund]') ? $refunds : $returns;

            return new Response(new Psr7Response(200, ['Content-Type' => 'application/json'], \json_encode([
                'IsError' => false, 'TotalResults' => \count($rows), 'Columns' => [], 'Results' => $rows,
            ], \JSON_THROW_ON_ERROR)));
        });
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
            'fkRefundHeaderId' => (string) Str::uuid(),
            'fkOrderId' => (string) Str::uuid(),
            'fkOrderItemId' => (string) Str::uuid(),
            'Amount' => '5.0000',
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
            'ActionedDate' => '2026-11-04T09:00:00',
            'Actioned' => 'True',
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
