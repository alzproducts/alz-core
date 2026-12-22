<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SeedsProductProfitOrders;
use Tests\Feature\Concerns\SeedsRelatedLinnworksOrders;
use Tests\Support\SameValue;
use Tests\TestCase;

#[CoversNothing]
final class ProductProfitReportFunctionTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsProductProfitOrders;
    use SeedsRelatedLinnworksOrders;

    /** The report statement PHP built before catalog.product_profit_report, with its `{…}` placeholders. */
    private const string PREVIOUS_SQL = 'tests/Fixtures/Catalog/product-profit-report-before-functions.sql';

    /** No seeded order or spend reaches this month, so an unfiltered report holds only what a test stores. */
    private const string FROM = '2031-03-01';

    private const string TO = '2031-03-31';

    private const string PLACED_FROM = '2031-03-01 00:00:00+00';

    private const string PLACED_BEFORE = '2031-04-01 00:00:00+01';

    private int $nextShopwiredExternalId = 2_144_000_000;

    private int $nextNumOrderId = 970_000_000;

    /** @return iterable<string, array{0: list<string>, 1: string|null, 2: bool, 3: string, 4: string, 5: int, 6: int}> */
    public static function requests(): iterable
    {
        yield 'no filters' => [[], null, true, 'profit', 'desc', 500, 0];
        yield 'account orders by units' => [[], 'ACCOUNT', true, 'units', 'asc', 500, 0];
        yield 'two SKUs without delivery' => [['PPF-A', 'PPF-UNSOLD'], null, false, 'net_sales', 'desc', 500, 0];
        yield 'second page by margin' => [[], null, true, 'margin_pct', 'desc', 2, 2];
        yield 'page past the last' => [[], null, true, 'sku', 'desc', 500, 500];
    }

    /**
     * @param list<string> $skus
     */
    #[Test]
    #[DataProvider('requests')]
    public function profit_report_function_matches_previous_sql(
        array $skus,
        ?string $paymentType,
        bool $includeDelivery,
        string $sortBy,
        string $direction,
        int $pageSize,
        int $offset,
    ): void {
        $this->seedReport();

        $previous = $this->previousReport($skus, $paymentType, $includeDelivery, $sortBy, $direction, $pageSize, $offset);
        $current = $this->report($skus, $paymentType, $includeDelivery, $sortBy, $direction, $pageSize, $offset);

        self::assertGreaterThan(0, $previous[0]->sku_count);
        SameValue::assert($previous, $current);
    }

    #[Test]
    public function an_unknown_sort_is_refused(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Unknown sort: title asc');

        $this->report([], null, true, 'title', 'asc', 500, 0);
    }

    private function seedReport(): void
    {
        $this->standardDeliveryCosts('3.50');
        $placed = ['order_placed_at' => '2031-03-05 10:00:00+00'];
        $this->order(
            [['sku' => 'PPF-A', 'total' => '30.000000', 'quantity' => 2], ['sku' => 'PPF-B', 'total' => '10.000000']],
            [...$placed, 'shipping_total_net' => '0.000000', 'shipping_method' => self::FREE_STANDARD],
        );
        $this->order([['sku' => 'PPF-A', 'total' => '15.000000', 'title' => 'Newer A']], [
            'order_placed_at' => '2031-03-31 22:30:00+00',
            'payment_method_raw' => 'Admin Order',
        ]);
        $this->order([['sku' => 'PPF-ZERO', 'total' => '0.000000']], $placed);
        $this->supplierCost('PPF-A', '4.0000');

        [$externalId] = $this->order([['sku' => 'PPF-R', 'total' => '100.000000', 'quantity' => 2]], $placed);
        $linnworksOrder = $this->linnworksOrder((string) $externalId, 'LW' . $externalId);
        $item = $this->linnworksItem($linnworksOrder, 'PPF-R', '20.0000', 2);
        $this->itemReturn($linnworksOrder, $item, 'RETURN');
        $this->itemRefund($linnworksOrder, $item, '12.00');

        $this->unsoldProduct('PPF-UNSOLD');
        $this->adSpend('ppf-a', '3.250000', 'google');
        $this->adSpend('PPF-A', '1.005000', 'bing');
        $this->adSpend('ppf-unsold', '4.500000', 'google');
        $this->adSpend('ppf-unknown', '6.000000', 'google');
    }

    /**
     * @param list<string> $skus
     *
     * @return list<object>
     */
    private function report(array $skus, ?string $paymentType, bool $includeDelivery, string $sortBy, string $direction, int $pageSize, int $offset): array
    {
        return DB::select(
            'SELECT * FROM catalog.product_profit_report(?, ?, ?, ?, ?, ?, ' . $this->skuArray($skus) . ', NULL, NULL, ?, ?, ?, ?)',
            [
                self::PLACED_FROM, self::PLACED_BEFORE, self::FROM, self::TO, $paymentType, $includeDelivery,
                ...$skus, $sortBy, $direction, $pageSize, $offset,
            ],
        );
    }

    /**
     * @param list<string> $skus
     *
     * @return list<object>
     */
    private function previousReport(array $skus, ?string $paymentType, bool $includeDelivery, string $sortBy, string $direction, int $pageSize, int $offset): array
    {
        $skuFilter = $skus === [] ? '' : ' = ANY (' . $this->skuArray($skus) . ')';
        $sql = \strtr(File::get(\base_path(self::PREVIOUS_SQL)), [
            '{filters}' => ($paymentType === null ? '' : ' AND l.payment_type = ?') . ($skus === [] ? '' : ' AND l.sku' . $skuFilter),
            '{spend_filters}' => $skus === [] ? '' : ' AND k.sku' . $skuFilter,
            '{order}' => $sortBy . ' ' . $direction . ' NULLS LAST, sku ASC',
        ]);

        return DB::select($sql, [
            self::PLACED_FROM, self::PLACED_BEFORE, self::PLACED_FROM, self::PLACED_BEFORE, self::FROM, self::TO,
            $includeDelivery, self::PLACED_FROM, self::PLACED_BEFORE,
            ...($paymentType === null ? [] : [$paymentType]), ...$skus, ...$skus, $pageSize, $offset,
        ]);
    }

    /**
     * @param list<string> $skus
     */
    private function skuArray(array $skus): string
    {
        return $skus === [] ? 'NULL' : 'ARRAY[' . \implode(', ', \array_fill(0, \count($skus), '?')) . ']::text[]';
    }

    private function adSpend(string $productItemId, string $cost, string $platform): void
    {
        DB::table('marketing.ad_product_daily_spend')->insert([
            'platform' => $platform,
            'date' => '2031-03-31',
            'campaign_id' => 501,
            'product_item_id' => $productItemId,
            'cost' => $cost,
            'clicks' => 1,
            'impressions' => 10,
        ]);
    }

    private function unsoldProduct(string $sku): void
    {
        $externalId = $this->nextShopwiredExternalId++;
        $now = '2026-11-01 10:00:00+00';

        DB::table('shopwired.products')->insert([
            'id' => \sprintf('%08x-0000-4000-8000-%012x', $externalId, 0),
            'external_id' => $externalId,
            'sku' => $sku,
            'title' => 'Unsold product',
            'description' => '<p>Product</p>',
            'slug' => 'ppf-' . $externalId,
            'url' => '/ppf-' . $externalId,
            'price' => '10.00',
            'stock' => 5,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => '[]',
            'images' => '[]',
            'custom_fields' => '{}',
            'filters' => '{}',
            'shopwired_created_at' => $now,
            'shopwired_updated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
