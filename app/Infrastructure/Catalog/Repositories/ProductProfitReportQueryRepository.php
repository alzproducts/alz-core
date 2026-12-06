<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\Enums\ProductProfitReportSortField;
use App\Application\Catalog\Queries\ProductProfitReportQueryParams;
use App\Application\Catalog\Results\ProductProfitReportResult;
use App\Application\Catalog\Results\ProductProfitReportRowDTO;
use App\Application\Catalog\Results\ProductProfitReportTotalsDTO;
use App\Application\Contracts\Catalog\ProductProfitReportQueryRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use App\Domain\ValueObjects\PaginatedList;
use App\Infrastructure\Database\DatabaseGateway;
use DateTimeInterface;
use Override;

/**
 * One statement reads catalog.product_profit_sale_lines, catalog.order_line_costs_between and
 * catalog.product_profit_line_adjustments_between over the same placed bounds, each once: each reference to a function
 * recomputes it whole. A returned unit leaves its line's units, net sales and cost in proportion to its quantity.
 *
 * @phpstan-type PageRow object{sku_count: int, total_orders: int, total_units: int, total_net_sales: string, total_cost: string, total_absorbed_delivery_estimate: string, total_refunds: string, total_profit: string, total_margin_pct: string|null, total_lines_without_cost: int, sku: string, title: string, orders: int, units: int, net_sales: string, cost: string, absorbed_delivery_estimate: string, refunds: string, profit: string, margin_pct: string|null, lines_without_cost: int}
 * @phpstan-type EmptyPageRow object{sku_count: int, total_orders: int, total_units: int, total_net_sales: string, total_cost: string, total_absorbed_delivery_estimate: string, total_refunds: string, total_profit: string, total_margin_pct: string|null, total_lines_without_cost: int, sku: null}
 */
final class ProductProfitReportQueryRepository implements ProductProfitReportQueryRepositoryInterface
{
    private const string REPORT_SQL = <<<'SQL'
        WITH
        line_cost AS MATERIALIZED (
            SELECT shopwired_order_line_id, unit_cost, cost_source
            FROM catalog.order_line_costs_between(?::timestamptz, ?::timestamptz)
        ),
        adjustment AS MATERIALIZED (
            SELECT shopwired_order_line_id, returned_units, refunds
            FROM catalog.product_profit_line_adjustments_between(?::timestamptz, ?::timestamptz)
        ),
        matched AS MATERIALIZED (
            SELECT
                l.shopwired_order_line_id,
                l.order_external_id,
                l.placed_at,
                l.sku,
                l.title,
                k.quantity,
                CASE WHEN r.returned = 0 THEN l.net_sales ELSE l.net_sales * k.quantity / l.quantity END AS net_sales,
                c.unit_cost * k.quantity AS cost,
                CASE WHEN ?::boolean THEN l.absorbed_delivery_estimate ELSE 0 END AS absorbed_delivery_estimate,
                coalesce(a.refunds, 0) AS refunds
            FROM catalog.product_profit_sale_lines l
            LEFT JOIN line_cost c ON c.shopwired_order_line_id = l.shopwired_order_line_id
            LEFT JOIN adjustment a ON a.shopwired_order_line_id = l.shopwired_order_line_id
            CROSS JOIN LATERAL (SELECT coalesce(a.returned_units, 0) AS returned) r
            CROSS JOIN LATERAL (SELECT l.quantity - r.returned AS quantity) k
            WHERE l.placed_at >= ?::timestamptz AND l.placed_at < ?::timestamptz {filters}
        ),
        per_sku AS (
            SELECT
                sku,
                (array_agg(title ORDER BY placed_at DESC, shopwired_order_line_id DESC))[1] AS title,
                count(DISTINCT order_external_id) AS orders,
                sum(quantity) AS units,
                round(sum(net_sales), 2) AS net_sales,
                round(coalesce(sum(cost), 0), 2) AS cost,
                round(coalesce(sum(absorbed_delivery_estimate), 0), 2) AS absorbed_delivery_estimate,
                round(coalesce(sum(refunds), 0), 2) AS refunds,
                count(*) FILTER (WHERE cost IS NULL) AS lines_without_cost
            FROM matched
            GROUP BY sku
        ),
        sku_row AS (
            SELECT s.*, p.profit, round(p.profit * 100 / nullif(s.net_sales, 0), 2) AS margin_pct
            FROM per_sku s
            CROSS JOIN LATERAL (SELECT s.net_sales - s.cost - s.absorbed_delivery_estimate - s.refunds AS profit) p
        ),
        page AS (
            SELECT *, row_number() OVER (ORDER BY {order}) AS position
            FROM sku_row
            ORDER BY {order}
            LIMIT ? OFFSET ?
        ),
        summed AS (
            SELECT
                count(DISTINCT order_external_id) AS orders,
                coalesce(sum(quantity), 0) AS units,
                round(coalesce(sum(net_sales), 0), 2) AS net_sales,
                round(coalesce(sum(cost), 0), 2) AS cost,
                round(coalesce(sum(absorbed_delivery_estimate), 0), 2) AS absorbed_delivery_estimate,
                round(coalesce(sum(refunds), 0), 2) AS refunds,
                count(*) FILTER (WHERE cost IS NULL) AS lines_without_cost
            FROM matched
        ),
        totals AS (
            SELECT t.*, p.profit, round(p.profit * 100 / nullif(t.net_sales, 0), 2) AS margin_pct
            FROM summed t
            CROSS JOIN LATERAL (SELECT t.net_sales - t.cost - t.absorbed_delivery_estimate - t.refunds AS profit) p
        )
        SELECT
            (SELECT count(*) FROM sku_row) AS sku_count,
            t.orders AS total_orders,
            t.units AS total_units,
            t.net_sales::text AS total_net_sales,
            t.cost::text AS total_cost,
            t.absorbed_delivery_estimate::text AS total_absorbed_delivery_estimate,
            t.refunds::text AS total_refunds,
            t.profit::text AS total_profit,
            t.margin_pct::text AS total_margin_pct,
            t.lines_without_cost AS total_lines_without_cost,
            p.sku,
            p.title,
            p.orders,
            p.units,
            p.net_sales::text AS net_sales,
            p.cost::text AS cost,
            p.absorbed_delivery_estimate::text AS absorbed_delivery_estimate,
            p.refunds::text AS refunds,
            p.profit::text AS profit,
            p.margin_pct::text AS margin_pct,
            p.lines_without_cost
        FROM totals t
        LEFT JOIN page p ON true
        ORDER BY p.position
        SQL;

    /** @var array<value-of<ProductProfitReportSortField>, string> */
    private const array SORT_COLUMNS = [
        'profit' => 'profit',
        'net_sales' => 'net_sales',
        'units' => 'units',
        'margin_pct' => 'margin_pct',
        'sku' => 'sku',
    ];

    public function __construct(
        private readonly DatabaseGateway $dbGateway,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function report(ProductProfitReportQueryParams $params): ProductProfitReportResult
    {
        [$sql, $bindings] = self::statement($params);

        /** @var non-empty-list<PageRow>|array{EmptyPageRow} $rows */
        $rows = $this->dbGateway->query(fn(): array => $this->dbGateway
            ->connection()
            ->select($sql, $bindings));

        return new ProductProfitReportResult(
            rows: PaginatedList::fromPage(
                items: self::items($rows),
                total: $rows[0]->sku_count,
                perPage: $params->pagination->perPage,
                currentPage: $params->pagination->page,
            ),
            totals: self::totals($rows[0]),
        );
    }

    /**
     * @param non-empty-list<PageRow>|array{EmptyPageRow} $rows
     *
     * @return list<ProductProfitReportRowDTO>
     */
    private static function items(array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (self::isPageRow($row)) {
                $items[] = self::skuRow($row);
            }
        }

        return $items;
    }

    /**
     * @param PageRow|EmptyPageRow $row
     *
     * @phpstan-assert-if-true PageRow $row
     */
    private static function isPageRow(object $row): bool
    {
        return $row->sku !== null;
    }

    /**
     * @param PageRow $row
     */
    private static function skuRow(object $row): ProductProfitReportRowDTO
    {
        return new ProductProfitReportRowDTO(
            sku: $row->sku,
            title: $row->title,
            orders: $row->orders,
            units: $row->units,
            netSales: DecimalMoney::fromString($row->net_sales),
            cost: DecimalMoney::fromString($row->cost),
            absorbedDeliveryEstimate: DecimalMoney::fromString($row->absorbed_delivery_estimate),
            refunds: DecimalMoney::fromString($row->refunds),
            profit: DecimalMoney::fromString($row->profit),
            marginPct: $row->margin_pct === null ? null : (float) $row->margin_pct,
            linesWithoutCost: $row->lines_without_cost,
        );
    }

    /**
     * @param PageRow|EmptyPageRow $row
     */
    private static function totals(object $row): ProductProfitReportTotalsDTO
    {
        return new ProductProfitReportTotalsDTO(
            orders: $row->total_orders,
            units: $row->total_units,
            netSales: DecimalMoney::fromString($row->total_net_sales),
            cost: DecimalMoney::fromString($row->total_cost),
            absorbedDeliveryEstimate: DecimalMoney::fromString($row->total_absorbed_delivery_estimate),
            refunds: DecimalMoney::fromString($row->total_refunds),
            profit: DecimalMoney::fromString($row->total_profit),
            marginPct: $row->total_margin_pct === null ? null : (float) $row->total_margin_pct,
            linesWithoutCost: $row->total_lines_without_cost,
        );
    }

    /**
     * @return array{string, list<bool|int|string>}
     */
    private static function statement(ProductProfitReportQueryParams $params): array
    {
        [$from, $before] = $params->placedAtHalfOpenBounds();
        [$filters, $filterBindings] = self::filters($params);
        $order = \sprintf(
            '%s %s NULLS LAST, sku ASC',
            self::SORT_COLUMNS[$params->sortField->value],
            \mb_strtoupper($params->sortDirection->value),
        );
        $perPage = $params->pagination->perPage;

        $placedFrom = $from->format(DateTimeInterface::ATOM);
        $placedBefore = $before->format(DateTimeInterface::ATOM);

        return [\str_replace(['{filters}', '{order}'], [$filters, $order], self::REPORT_SQL), [
            $placedFrom,
            $placedBefore,
            $placedFrom,
            $placedBefore,
            $params->includeAbsorbedDeliveryEstimate,
            $placedFrom,
            $placedBefore,
            ...$filterBindings,
            $perPage,
            ($params->pagination->page - 1) * $perPage,
        ]];
    }

    /**
     * @return array{string, list<string>}
     */
    private static function filters(ProductProfitReportQueryParams $params): array
    {
        $sql = '';
        $bindings = [];

        $paymentType = $params->paymentType->orderPaymentType();
        if ($paymentType !== null) {
            $sql .= ' AND l.payment_type = ?';
            $bindings[] = $paymentType;
        }

        if ($params->skus !== []) {
            $sql .= ' AND l.sku IN (' . \implode(', ', \array_fill(0, \count($params->skus), '?')) . ')';
            \array_push($bindings, ...$params->skus);
        }

        return [$sql, $bindings];
    }
}
