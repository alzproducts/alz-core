<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\LookupTables;

use App\Application\Contracts\LookupTableProviderInterface;
use App\Domain\Catalog\Order\ValueObjects\OrderAnalyticsHash;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Mixpanel\MixpanelConfig;
use DateMalformedStringException;
use DateTimeImmutable;

final readonly class OrderLookupTableProvider implements LookupTableProviderInterface
{
    /** @see https://github.com/alzproducts/alz-core/issues/134 */
    private const string FALLBACK_HASH_PERIOD_START = '2025-09-01';

    private const string FALLBACK_HASH_PERIOD_END_EXCLUSIVE = '2026-01-27';

    private const string FALLBACK_SALT_PREFIX = 'alz-';

    public function __construct(
        private MixpanelConfig $config,
        private DatabaseGateway $database,
    ) {}

    public function getTableKey(): string
    {
        return 'order_enrichment';
    }

    public function getSourceName(): string
    {
        return 'ShopWired Orders';
    }

    /**
     * @return list<string>
     */
    public function getHeaders(): array
    {
        return [
            'order_id_hashed',
            'user_is_credit',
            'user_account_created_at',
            'user_company_name',
            'user_is_trade',
            'order_is_first_order',
            'user_total_orders',
            'user_lifetime_value',
        ];
    }

    /**
     * @return list<list<string>>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws MalformedStoredDataException
     */
    public function fetchRows(): array
    {
        /** @var list<object{reference: string, order_placed_at: string, user_is_credit: bool, user_account_created_at: string|null, user_company_name: string|null, user_is_trade: bool, order_is_first_order: bool, user_total_orders: string, user_lifetime_value: string}> $results */
        $results = $this->database->query(
            fn(): array => $this->database->connection()->select($this->buildQuery()),
        );

        try {
            return $this->rowsFor($results);
        } catch (DateMalformedStringException $e) {
            throw new MalformedStoredDataException('mixpanel order lookup', 'order_placed_at is not a valid timestamp', $e);
        }
    }

    /**
     * @param list<object{reference: string, order_placed_at: string, user_is_credit: bool, user_account_created_at: string|null, user_company_name: string|null, user_is_trade: bool, order_is_first_order: bool, user_total_orders: string, user_lifetime_value: string}> $results
     *
     * @return list<list<string>>
     *
     * @throws DateMalformedStringException
     */
    private function rowsFor(array $results): array
    {
        $rows = [];
        $fallbackPeriodStart = new DateTimeImmutable(self::FALLBACK_HASH_PERIOD_START);
        $fallbackPeriodEndExclusive = new DateTimeImmutable(self::FALLBACK_HASH_PERIOD_END_EXCLUSIVE);

        foreach ($results as $row) {
            $orderPlacedAt = new DateTimeImmutable($row->order_placed_at);

            $standardHash = OrderAnalyticsHash::fromReference((int) $row->reference, $this->config->frontendOrderHashSalt);
            $rows[] = $this->buildRow($standardHash->value, $row);

            if ($orderPlacedAt >= $fallbackPeriodStart && $orderPlacedAt < $fallbackPeriodEndExclusive) {
                $rows[] = $this->buildRow(self::frontendFallbackHash($row->reference, $orderPlacedAt), $row);
            }
        }

        return $rows;
    }

    private static function frontendFallbackHash(string $reference, DateTimeImmutable $orderPlacedAt): string
    {
        return \hash('sha256', $reference . self::FALLBACK_SALT_PREFIX . $orderPlacedAt->getTimestamp());
    }

    /**
     * @param object{user_is_credit: bool, user_account_created_at: string|null, user_company_name: string|null, user_is_trade: bool, order_is_first_order: bool, user_total_orders: string, user_lifetime_value: string} $row
     *
     * @return list<string>
     */
    private function buildRow(string $hash, object $row): array
    {
        return [
            $hash,
            $row->user_is_credit ? 'true' : 'false',
            $row->user_account_created_at ?? '',
            $row->user_company_name ?? '',
            $row->user_is_trade ? 'true' : 'false',
            $row->order_is_first_order ? 'true' : 'false',
            $row->user_total_orders,
            \number_format((float) $row->user_lifetime_value, 2, '.', ''),
        ];
    }

    private function buildQuery(): string
    {
        return <<<'SQL'
            SELECT
                o.reference,
                o.order_placed_at,
                c.is_credit_enabled AS user_is_credit,
                c.shopwired_created_at AS user_account_created_at,
                c.company_name AS user_company_name,
                c.is_trade AS user_is_trade,
                CASE
                    WHEN o.lifecycle_status NOT IN ('cancelled', 'refunded')
                         AND ROW_NUMBER() OVER (
                             PARTITION BY o.customer_id
                             ORDER BY CASE WHEN o.lifecycle_status IN ('cancelled', 'refunded') THEN 1 ELSE 0 END,
                                      o.order_placed_at
                         ) = 1
                    THEN true
                    ELSE false
                END AS order_is_first_order,
                COUNT(*) FILTER (WHERE o.lifecycle_status NOT IN ('cancelled', 'refunded'))
                    OVER (PARTITION BY o.customer_id) AS user_total_orders,
                COALESCE(
                    SUM(o.sub_total_net) FILTER (WHERE o.lifecycle_status NOT IN ('cancelled', 'refunded'))
                    OVER (PARTITION BY o.customer_id),
                    0
                ) AS user_lifetime_value
            FROM shopwired.orders_deduplicated o
            JOIN shopwired.customers c ON c.external_id = o.customer_id
            SQL;
    }
}
