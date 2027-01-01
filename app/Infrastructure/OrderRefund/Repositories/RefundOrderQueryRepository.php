<?php

declare(strict_types=1);

namespace App\Infrastructure\OrderRefund\Repositories;

use App\Application\Contracts\OrderRefund\RefundOrderQueryRepositoryInterface;
use App\Application\OrderRefund\DTOs\RefundOrderDTO;
use App\Application\OrderRefund\DTOs\RefundOrderItemDTO;
use App\Application\OrderRefund\DTOs\RefundOrderRatesDTO;
use App\Domain\Catalog\Order\ValueObjects\OrderStatusType;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Database\DatabaseGateway;
use Override;

final readonly class RefundOrderQueryRepository implements RefundOrderQueryRepositoryInterface
{
    private const string SHOPWIRED_SOURCE = 'SHOPWIRED';

    /** VAT worked out from two rounded amounts can be this far from the exact figure. */
    private const int ROUNDING_PENCE = 1;

    private const string ORDERS_SQL = <<<'SQL'
        SELECT lower(l.linnworks_order_id::text) AS linnworks_order_id, s.external_id, s.reference
        FROM linnworks.orders AS l
        CROSS JOIN LATERAL (
            SELECT
                CASE WHEN l.secondary_reference ~ '^[0-9]{1,9}$' THEN l.secondary_reference::int END AS external_id,
                CASE WHEN l.reference_num ~ '^A[0-9]{1,9}$' THEN substr(l.reference_num, 2)::int END AS reference
        ) AS k
        CROSS JOIN LATERAL (
            SELECT o.external_id, o.reference
            FROM shopwired.orders_deduplicated AS o
            WHERE o.external_id = k.external_id OR o.reference = k.reference
            ORDER BY (o.external_id IS NOT DISTINCT FROM k.external_id) DESC
            LIMIT 1
        ) AS s
        WHERE l.source = ? AND l.linnworks_order_id = ANY (?::uuid[])
        SQL;

    private const string STATUS_SQL = <<<'SQL'
        SELECT status_id
        FROM shopwired.orders_deduplicated
        WHERE status_name = ? AND status_id IS NOT NULL
        ORDER BY order_placed_at DESC
        LIMIT 1
        SQL;

    private const string ITEMS_SQL = <<<'SQL'
        SELECT lower(row_id::text) AS row_id, sku, title, tax_rate::text AS tax_rate
        FROM linnworks.order_items
        WHERE linnworks_order_id = ?::uuid AND sku <> ''
        SQL;

    private const string POSTAGE_SQL = <<<'SQL'
        SELECT postage_cost::text AS gross, postage_cost_ex_tax::text AS net
        FROM linnworks.orders
        WHERE linnworks_order_id = ?::uuid
        SQL;

    public function __construct(
        private DatabaseGateway $dbGateway,
    ) {}

    /**
     * @param list<Guid> $linnworksOrderIds
     *
     * @return array<string, RefundOrderDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function shopwiredOrders(array $linnworksOrderIds): array
    {
        $ids = '{' . \implode(',', \array_map(static fn(Guid $id): string => $id->value, $linnworksOrderIds)) . '}';

        /** @var list<object{linnworks_order_id: string, external_id: int, reference: int}> $rows */
        $rows = $this->select(self::ORDERS_SQL, [self::SHOPWIRED_SOURCE, $ids]);

        $orders = [];
        foreach ($rows as $row) {
            $orders[$row->linnworks_order_id] = new RefundOrderDTO($row->external_id, $row->reference);
        }

        return $orders;
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function statusId(OrderStatusType $status): ?int
    {
        /** @var list<object{status_id: int}> $rows */
        $rows = $this->select(self::STATUS_SQL, [$status->value]);

        return ($rows[0] ?? null)?->status_id;
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function rates(Guid $linnworksOrderId): RefundOrderRatesDTO
    {
        /** @var list<object{row_id: string, sku: string, title: string, tax_rate: string|null}> $rows */
        $rows = $this->select(self::ITEMS_SQL, [$linnworksOrderId->value]);
        /** @var list<object{gross: string|null, net: string|null}> $postage */
        $postage = $this->select(self::POSTAGE_SQL, [$linnworksOrderId->value]);

        $items = [];
        foreach ($rows as $row) {
            $items[$row->row_id] = new RefundOrderItemDTO(Sku::fromTrusted($row->sku), $row->title, self::rate($row->tax_rate));
        }

        return new RefundOrderRatesDTO($items, self::shippingRate(($postage[0] ?? null)?->gross, ($postage[0] ?? null)?->net));
    }

    private static function rate(?string $percentage): ?SupportedVatRate
    {
        return $percentage === null
            ? null
            : \array_find(SupportedVatRate::cases(), static fn(SupportedVatRate $rate): bool => \is_numeric($percentage) && (float) $percentage === (float) $rate->value);
    }

    private static function shippingRate(?string $gross, ?string $net): ?SupportedVatRate
    {
        if ($gross === null || $net === null) {
            return null;
        }

        $charged = PenceAmount::fromDecimal($gross);
        $vat = $charged->less(PenceAmount::fromDecimal($net));

        return $charged->isZero() ? null : \array_find(
            SupportedVatRate::cases(),
            static fn(SupportedVatRate $rate): bool => \abs($charged->vatIncluded($rate->value)->pence - $vat->pence) <= self::ROUNDING_PENCE,
        );
    }

    /**
     * @param list<string> $bindings
     *
     * @return list<mixed>
     *
     * @throws DatabaseExceptionInterface
     */
    private function select(string $sql, array $bindings): array
    {
        return $this->dbGateway->query(fn(): array => \array_values($this->dbGateway->connection()->select($sql, $bindings)));
    }
}
