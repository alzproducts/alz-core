<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\Queries\ProductProfitReportQueryParams;
use App\Application\Catalog\Results\ProductProfitReportResult;
use App\Application\Catalog\Results\ProductProfitReportRowDTO;
use App\Application\Catalog\Results\ProductProfitReportRowTotalsDTO;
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
 * @phpstan-type PageRow object{sku_count: int, total_orders: int, total_units: int, total_net_sales: string, total_cost: string, total_absorbed_delivery_estimate: string, total_refunds: string, total_ad_spend: string, total_profit: string, total_margin_pct: string|null, total_lines_without_cost: int, unattributed_ad_spend: string, sku: string, title: string, orders: int, units: int, net_sales: string, cost: string, absorbed_delivery_estimate: string, refunds: string, ad_spend: string, profit: string, margin_pct: string|null, lines_without_cost: int}
 * @phpstan-type EmptyPageRow object{sku_count: int, total_orders: int, total_units: int, total_net_sales: string, total_cost: string, total_absorbed_delivery_estimate: string, total_refunds: string, total_ad_spend: string, total_profit: string, total_margin_pct: string|null, total_lines_without_cost: int, unattributed_ad_spend: string, sku: null}
 */
final class ProductProfitReportQueryRepository implements ProductProfitReportQueryRepositoryInterface
{
    private const string REPORT_SQL = <<<'SQL'
        SELECT *
        FROM catalog.product_profit_report(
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
            rowTotals: self::rowTotals($rows[0]),
            unattributedAdSpend: $params->skus === [] ? DecimalMoney::fromString($rows[0]->unattributed_ad_spend) : null,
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
            adSpend: DecimalMoney::fromString($row->ad_spend),
            profit: DecimalMoney::fromString($row->profit),
            marginPct: $row->margin_pct === null ? null : (float) $row->margin_pct,
            linesWithoutCost: $row->lines_without_cost,
        );
    }

    /**
     * @param PageRow|EmptyPageRow $row
     */
    private static function rowTotals(object $row): ProductProfitReportRowTotalsDTO
    {
        return new ProductProfitReportRowTotalsDTO(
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
    private static function statement(ProductProfitReportQueryParams $params): array
    {
        [$from, $before] = $params->placedAtHalfOpenBounds();
        $perPage = $params->pagination->perPage;
        $adPlatforms = \array_column($params->adPlatforms, 'value');

        $sql = \strtr(self::REPORT_SQL, [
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
            $params->sortField->value,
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
