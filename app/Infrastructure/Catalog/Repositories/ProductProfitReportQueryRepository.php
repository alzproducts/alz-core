<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\Enums\ProductProfitByProductSortField;
use App\Application\Catalog\Enums\ProductProfitReportSortField;
use App\Application\Catalog\Queries\ProductProfitReportQueryParams;
use App\Application\Catalog\Results\ProductProfitByProductRowDTO;
use App\Application\Catalog\Results\ProductProfitFiguresDTO;
use App\Application\Catalog\Results\ProductProfitReportResult;
use App\Application\Catalog\Results\ProductProfitReportRowDTO;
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
 * @phpstan-type SkuRow object{sku_count: int, total_orders: int, total_units: int, total_net_sales: string, total_cost: string, total_absorbed_delivery_estimate: string, total_refunds: string, total_ad_spend: string, total_profit: string, total_margin_pct: string|null, total_lines_without_cost: int, unattributed_ad_spend: string, sku: string, title: string, shopwired_product_id: int, orders: int, units: int, net_sales: string, cost: string, absorbed_delivery_estimate: string, refunds: string, ad_spend: string, profit: string, margin_pct: string|null, lines_without_cost: int}
 * @phpstan-type EmptySkuPage object{sku_count: int, total_orders: int, total_units: int, total_net_sales: string, total_cost: string, total_absorbed_delivery_estimate: string, total_refunds: string, total_ad_spend: string, total_profit: string, total_margin_pct: string|null, total_lines_without_cost: int, unattributed_ad_spend: string, sku: null}
 * @phpstan-type ProductRow object{product_count: int, total_orders: int, total_units: int, total_net_sales: string, total_cost: string, total_absorbed_delivery_estimate: string, total_refunds: string, total_ad_spend: string, total_profit: string, total_margin_pct: string|null, total_lines_without_cost: int, unattributed_ad_spend: string, shopwired_product_id: int, title: string, sku_count: int, orders: int, units: int, net_sales: string, cost: string, absorbed_delivery_estimate: string, refunds: string, ad_spend: string, profit: string, margin_pct: string|null, lines_without_cost: int}
 * @phpstan-type EmptyProductPage object{product_count: int, total_orders: int, total_units: int, total_net_sales: string, total_cost: string, total_absorbed_delivery_estimate: string, total_refunds: string, total_ad_spend: string, total_profit: string, total_margin_pct: string|null, total_lines_without_cost: int, unattributed_ad_spend: string, shopwired_product_id: null}
 */
final class ProductProfitReportQueryRepository implements ProductProfitReportQueryRepositoryInterface
{
    private const string REPORT_SQL = <<<'SQL'
        SELECT *
        FROM {function}(
            placed_from => ?::timestamptz,
            placed_before => ?::timestamptz,
            spend_from => ?::date,
            spend_to => ?::date,
            only_payment_type => ?::text,
            include_absorbed_delivery_estimate => ?::boolean,
            only_skus => {skus}::text[],
            ad_platforms => {ad_platforms}::text[],
            ad_campaign_ids => {ad_campaign_ids}::bigint[],
            sort_by => ?::text,
            sort_direction => ?::text,
            page_size => ?::bigint,
            page_offset => ?::bigint
        )
        SQL;

    public function __construct(
        private readonly DatabaseGateway $dbGateway,
    ) {}

    /**
     * @return ProductProfitReportResult<ProductProfitReportRowDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function report(ProductProfitReportQueryParams $params, ProductProfitReportSortField $sortField): ProductProfitReportResult
    {
        /** @var non-empty-list<SkuRow>|array{EmptySkuPage} $rows */
        $rows = $this->select('catalog.product_profit_report', $params, $sortField->value);

        $items = [];
        foreach ($rows as $row) {
            if (self::isSkuRow($row)) {
                $items[] = new ProductProfitReportRowDTO($row->sku, $row->title, $row->shopwired_product_id, self::rowFigures($row));
            }
        }

        return new ProductProfitReportResult(
            rows: self::page($items, $rows[0]->sku_count, $params),
            rowTotals: self::totalFigures($rows[0]),
            unattributedAdSpend: self::unattributedAdSpend($rows[0], $params),
        );
    }

    /**
     * @return ProductProfitReportResult<ProductProfitByProductRowDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function reportByProduct(ProductProfitReportQueryParams $params, ProductProfitByProductSortField $sortField): ProductProfitReportResult
    {
        /** @var non-empty-list<ProductRow>|array{EmptyProductPage} $rows */
        $rows = $this->select('catalog.product_profit_report_by_product', $params, $sortField->value);

        $items = [];
        foreach ($rows as $row) {
            if (self::isProductRow($row)) {
                $items[] = new ProductProfitByProductRowDTO($row->shopwired_product_id, $row->title, $row->sku_count, self::rowFigures($row));
            }
        }

        return new ProductProfitReportResult(
            rows: self::page($items, $rows[0]->product_count, $params),
            rowTotals: self::totalFigures($rows[0]),
            unattributedAdSpend: self::unattributedAdSpend($rows[0], $params),
        );
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function select(string $function, ProductProfitReportQueryParams $params, string $sortField): array
    {
        [$sql, $bindings] = self::statement($function, $params, $sortField);

        return $this->dbGateway->query(fn(): array => $this->dbGateway
            ->connection()
            ->select($sql, $bindings));
    }

    /**
     * @param SkuRow|EmptySkuPage $row
     *
     * @phpstan-assert-if-true SkuRow $row
     */
    private static function isSkuRow(object $row): bool
    {
        return $row->sku !== null;
    }

    /**
     * @param ProductRow|EmptyProductPage $row
     *
     * @phpstan-assert-if-true ProductRow $row
     */
    private static function isProductRow(object $row): bool
    {
        return $row->shopwired_product_id !== null;
    }

    /**
     * @template TRow of ProductProfitReportRowDTO|ProductProfitByProductRowDTO
     *
     * @param list<TRow> $items
     *
     * @return PaginatedList<TRow>
     */
    private static function page(array $items, int $total, ProductProfitReportQueryParams $params): PaginatedList
    {
        return PaginatedList::fromPage(
            items: $items,
            total: $total,
            perPage: $params->pagination->perPage,
            currentPage: $params->pagination->page,
        );
    }

    /**
     * @param SkuRow|EmptySkuPage|ProductRow|EmptyProductPage $row
     */
    private static function unattributedAdSpend(object $row, ProductProfitReportQueryParams $params): ?DecimalMoney
    {
        return $params->skus === [] ? DecimalMoney::fromString($row->unattributed_ad_spend) : null;
    }

    /**
     * @param SkuRow|ProductRow $row
     */
    private static function rowFigures(object $row): ProductProfitFiguresDTO
    {
        return new ProductProfitFiguresDTO(
            orders: $row->orders,
            units: $row->units,
            netSales: DecimalMoney::fromString($row->net_sales),
            cost: DecimalMoney::fromString($row->cost),
            absorbedDeliveryEstimate: DecimalMoney::fromString($row->absorbed_delivery_estimate),
            refunds: DecimalMoney::fromString($row->refunds),
            adSpend: DecimalMoney::fromString($row->ad_spend),
            profit: DecimalMoney::fromString($row->profit),
            marginPct: $row->margin_pct === null ? null : (float) $row->margin_pct,
            linesWithoutCost: $row->lines_without_cost,
        );
    }

    /**
     * @param SkuRow|EmptySkuPage|ProductRow|EmptyProductPage $row
     */
    private static function totalFigures(object $row): ProductProfitFiguresDTO
    {
        return new ProductProfitFiguresDTO(
            orders: $row->total_orders,
            units: $row->total_units,
            netSales: DecimalMoney::fromString($row->total_net_sales),
            cost: DecimalMoney::fromString($row->total_cost),
            absorbedDeliveryEstimate: DecimalMoney::fromString($row->total_absorbed_delivery_estimate),
            refunds: DecimalMoney::fromString($row->total_refunds),
            adSpend: DecimalMoney::fromString($row->total_ad_spend),
            profit: DecimalMoney::fromString($row->total_profit),
            marginPct: $row->total_margin_pct === null ? null : (float) $row->total_margin_pct,
            linesWithoutCost: $row->total_lines_without_cost,
        );
    }

    /**
     * @return array{string, list<bool|int|string|null>}
     */
    private static function statement(string $function, ProductProfitReportQueryParams $params, string $sortField): array
    {
        [$from, $before] = $params->placedAtHalfOpenBounds();
        $perPage = $params->pagination->perPage;
        $adPlatforms = \array_column($params->adPlatforms, 'value');

        $sql = \strtr(self::REPORT_SQL, [
            '{function}' => $function,
            '{skus}' => self::arrayPlaceholder($params->skus),
            '{ad_platforms}' => self::arrayPlaceholder($adPlatforms),
            '{ad_campaign_ids}' => self::arrayPlaceholder($params->adCampaignIds),
        ]);

        return [$sql, [
            $from->format(DateTimeInterface::ATOM),
            $before->format(DateTimeInterface::ATOM),
            $params->placedOnLondonDaysInclusive->from->format('Y-m-d'),
            $params->placedOnLondonDaysInclusive->to->format('Y-m-d'),
            $params->paymentType->orderPaymentType()?->value,
            $params->includeAbsorbedDeliveryEstimate,
            ...$params->skus,
            ...$adPlatforms,
            ...$params->adCampaignIds,
            $sortField,
            $params->sortDirection->value,
            $perPage,
            ($params->pagination->page - 1) * $perPage,
        ]];
    }

    /**
     * @param list<int|string> $values
     */
    private static function arrayPlaceholder(array $values): string
    {
        return $values === [] ? 'NULL' : 'ARRAY[' . \implode(', ', \array_fill(0, \count($values), '?')) . ']';
    }
}
