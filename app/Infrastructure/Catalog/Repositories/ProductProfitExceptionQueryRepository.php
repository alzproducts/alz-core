<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\Enums\ProductProfitExceptionReason;
use App\Application\Catalog\Queries\ProductProfitExceptionsQueryParams;
use App\Application\Catalog\Results\ProductProfitExceptionDTO;
use App\Application\Contracts\Catalog\ProductProfitExceptionQueryRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use App\Domain\ValueObjects\PaginatedList;
use App\Infrastructure\Database\DatabaseGateway;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use LogicException;
use Override;

/**
 * One statement counts and pages the exceptions, as each reference to the function recomputes it whole. A page past the
 * last still returns one row, holding the total and a null sku.
 *
 * @phpstan-type PageRow object{total: int, order_reference: int, order_external_id: int, placed_at: string, sku: string, title: string, quantity: int, net_sales: string, reasons: non-empty-string}
 * @phpstan-type EmptyPageRow object{total: int, sku: null}
 */
final class ProductProfitExceptionQueryRepository implements ProductProfitExceptionQueryRepositoryInterface
{
    private const string SQL = <<<'SQL'
        WITH
        exception AS MATERIALIZED (
            SELECT *
            FROM catalog.product_profit_exceptions_between(?::timestamptz, ?::timestamptz) e
            WHERE true {filters}
        ),
        page AS (
            SELECT *
            FROM exception
            ORDER BY placed_at DESC, order_external_id DESC, sku, shopwired_order_line_id
            LIMIT ? OFFSET ?
        )
        SELECT
            t.total,
            o.reference AS order_reference,
            p.order_external_id,
            p.placed_at,
            p.sku,
            p.title,
            p.quantity,
            p.net_sales::text AS net_sales,
            array_to_string(p.reasons, ',') AS reasons
        FROM (SELECT count(*) AS total FROM exception) t
        LEFT JOIN (page p JOIN shopwired.orders o ON o.external_id = p.order_external_id) ON true
        ORDER BY p.placed_at DESC, p.order_external_id DESC, p.sku, p.shopwired_order_line_id
        SQL;

    /** Matches every SKU a product was sold under, as the profit report's SKU filter does. */
    private const string SKU_FILTER = <<<'SQL'
         AND e.sku IN (
            SELECT coalesce(sold.map_sku, w.sku)
            FROM unnest(ARRAY[{skus}]::text[]) AS w(sku)
            LEFT JOIN catalog.sku_aliases wanted ON wanted.map_sku = w.sku
            LEFT JOIN catalog.sku_aliases sold ON sold.live_sku = wanted.live_sku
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
    public function exceptions(ProductProfitExceptionsQueryParams $params): PaginatedList
    {
        [$sql, $bindings] = self::statement($params);

        /** @var non-empty-list<PageRow>|array{EmptyPageRow} $rows */
        $rows = $this->dbGateway->query(fn(): array => $this->dbGateway
            ->connection()
            ->select($sql, $bindings));

        return PaginatedList::fromPage(
            items: self::items($rows),
            total: $rows[0]->total,
            perPage: $params->pagination->perPage,
            currentPage: $params->pagination->page,
        );
    }

    /**
     * @param non-empty-list<PageRow>|array{EmptyPageRow} $rows
     *
     * @return list<ProductProfitExceptionDTO>
     */
    private static function items(array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (self::isPageRow($row)) {
                $items[] = self::item($row);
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
    private static function item(object $row): ProductProfitExceptionDTO
    {
        return new ProductProfitExceptionDTO(
            orderReference: $row->order_reference,
            orderExternalId: $row->order_external_id,
            placedAt: CarbonImmutable::parse($row->placed_at)->toDateTimeImmutable(),
            sku: $row->sku,
            title: $row->title,
            quantity: $row->quantity,
            netSales: DecimalMoney::fromString($row->net_sales),
            reasons: \array_map(self::reason(...), \explode(',', $row->reasons)),
        );
    }

    private static function reason(string $code): ProductProfitExceptionReason
    {
        return ProductProfitExceptionReason::tryFrom($code)
            ?? throw new LogicException("catalog.product_profit_exceptions_between returned an unknown reason: {$code}");
    }

    /**
     * @return array{string, list<int|string>}
     */
    private static function statement(ProductProfitExceptionsQueryParams $params): array
    {
        [$from, $before] = $params->placedAtHalfOpenBounds();
        [$filters, $filterBindings] = self::filters($params);
        $perPage = $params->pagination->perPage;

        return [\str_replace('{filters}', $filters, self::SQL), [
            $from->format(DateTimeInterface::ATOM),
            $before->format(DateTimeInterface::ATOM),
            ...$filterBindings,
            $perPage,
            ($params->pagination->page - 1) * $perPage,
        ]];
    }

    /**
     * @return array{string, list<string>}
     */
    private static function filters(ProductProfitExceptionsQueryParams $params): array
    {
        $sql = '';
        $bindings = [];

        $paymentType = $params->paymentType->orderPaymentType();
        if ($paymentType !== null) {
            $sql .= ' AND e.payment_type = ?';
            $bindings[] = $paymentType->value;
        }

        if ($params->skus !== []) {
            $sql .= \str_replace('{skus}', \implode(', ', \array_fill(0, \count($params->skus), '?')), self::SKU_FILTER);
            $bindings = [...$bindings, ...$params->skus];
        }

        return [$sql, $bindings];
    }
}
