<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use App\Application\Catalog\Queries\ProductProfitReportQueryParams;
use App\Application\Catalog\Results\ProductProfitReportRowDTO;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Catalog\Repositories\ProductProfitReportQueryRepository;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\TestCase;

#[CoversNothing]
final class ProductProfitDailyBetweenTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;

    private const array SKUS = ['PPD-A', 'PPD-B', 'PPD-C'];

    private int $nextShopwiredExternalId = 2_146_000_000;

    #[Test]
    public function its_per_sku_net_sales_cost_and_gross_profit_equal_the_product_profit_reports(): void
    {
        $this->standardDeliveryCosts('3.50');
        $this->supplierCost('PPD-A', '4.0000');
        $this->supplierCost('PPD-B', '1.2500');
        $this->order([
            ['sku' => 'PPD-A', 'total' => '30.000000', 'quantity' => 2],
            ['sku' => 'PPD-B', 'total' => '10.000000'],
        ], ['order_placed_at' => '2026-11-03 10:00:00+00', 'shipping_total_net' => '0.000000', 'shipping_method' => self::FREE_STANDARD]);
        $this->order([['sku' => 'PPD-A', 'total' => '17.500000']], ['order_placed_at' => '2026-11-20 16:00:00+00']);
        $this->order([['sku' => 'PPD-B', 'total' => '5.000000', 'quantity' => 3]], [
            'order_placed_at' => '2026-11-21 09:00:00+00',
            'payment_method_raw' => 'Admin Order',
        ]);
        $this->order([['sku' => 'PPD-C', 'total' => '12.000000']], ['order_placed_at' => '2026-11-25 12:00:00+00']);

        $report = [];
        foreach ($this->report('2026-11-01', '2026-11-30') as $row) {
            $report[$row->sku] = [$row->netSales->toString(), $row->cost->toString(), $row->profit->toString(), $row->linesWithoutCost];
        }
        $daily = [];
        foreach (DB::select(
            // The report rounds each figure before taking profit, so gross profit is compared at the report's precision.
            'SELECT sku, round(sum(net_sales), 2)::text AS net_sales, round(sum(cost), 2)::text AS cost,
                    (round(sum(net_sales), 2) - round(sum(cost), 2) - round(sum(absorbed_delivery_estimate), 2)
                        - round(sum(refunds), 2))::text AS gross_profit,
                    sum(lines_without_cost)::int AS lines_without_cost,
                    sum(gross_profit) = sum(net_sales) - sum(cost) - sum(absorbed_delivery_estimate) - sum(refunds)
                        AS gross_profit_is_exact
             FROM catalog.product_profit_daily_between(?, ?)
             WHERE sku IN (?, ?, ?)
             GROUP BY sku',
            ['2026-11-01 00:00:00+00', '2026-12-01 00:00:00+00', ...self::SKUS],
        ) as $row) {
            self::assertTrue($row->gross_profit_is_exact);
            $daily[$row->sku] = [$row->net_sales, $row->cost, $row->gross_profit, $row->lines_without_cost];
        }
        \ksort($report);
        \ksort($daily);

        self::assertSame(self::SKUS, \array_keys($report));
        self::assertSame($report, $daily);
    }

    #[Test]
    public function it_buckets_lines_by_the_london_day_placed(): void
    {
        $this->order([['sku' => 'PPD-A', 'total' => '30.000000']], ['order_placed_at' => '2026-07-01 23:30:00+00']);

        $days = DB::select(
            'SELECT placed_on::text AS placed_on, orders, units FROM catalog.product_profit_daily_between(?, ?) WHERE sku = ?',
            ['2026-07-01 00:00:00+01', '2026-07-03 00:00:00+01', 'PPD-A'],
        );

        self::assertSame([['placed_on' => '2026-07-02', 'orders' => 1, 'units' => 1]], \array_map(
            static fn(object $day): array => (array) $day,
            $days,
        ));
    }

    /** @return list<ProductProfitReportRowDTO> */
    private function report(string $from, string $to): array
    {
        $params = new ProductProfitReportQueryParams(
            placedOnLondonDaysInclusive: new DateRange(new DateTimeImmutable($from), new DateTimeImmutable($to)),
            pagination: PageRequest::from(page: 1, perPage: 100),
            skus: self::SKUS,
        );

        return $this->app->make(ProductProfitReportQueryRepository::class)->report($params)->rows->items;
    }
}
