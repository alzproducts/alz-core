<?php

declare(strict_types=1);

namespace App\Infrastructure\Ingest\Checkout\Repositories;

use App\Application\Checkout\DTOs\LoggedBasketDTO;
use App\Application\Checkout\DTOs\OrderCheckoutRecordDTO;
use App\Application\Checkout\DTOs\VatReliefDeclarationDTO;
use App\Application\Contracts\Checkout\OrderCheckoutRecordQueryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Database\DatabaseGateway;
use DateMalformedStringException;
use DateTimeImmutable;
use Override;

final readonly class OrderCheckoutRecordQueryRepository implements OrderCheckoutRecordQueryInterface
{
    /** Longest time between a basket being logged and its order being placed. */
    private const int MATCH_WINDOW_MINUTES = 30;

    private const string ORDER_SQL = <<<'SQL'
        SELECT
            coalesce(comments, '') AS comments,
            delivery_date IS NOT NULL AS has_delivery_date,
            trim(split_part(customer_device_info->>'ipAddress', ',', 1)) AS ip_address
        FROM shopwired.orders
        WHERE external_id = ?::bigint
        SQL;

    private const string BASKET_SQL = <<<'SQL'
        SELECT
            b.gift_note,
            b.delivery_date,
            (b.vat_relief->>'eligible')::boolean AS vat_relief_eligible,
            b.vat_relief->>'name' AS vat_relief_name,
            b.vat_relief->>'condition' AS vat_relief_condition,
            EXISTS (
                SELECT 1
                FROM shopwired.orders other
                WHERE other.reference <> o.reference
                    AND other.total = o.total
                    AND trim(split_part(other.customer_device_info->>'ipAddress', ',', 1))
                        = trim(split_part(o.customer_device_info->>'ipAddress', ',', 1))
                    AND other.order_placed_at BETWEEN b.created_at AND b.created_at + make_interval(mins => ?)
            ) AS fits_another_order
        FROM shopwired.orders o
        JOIN checkout.basket_snapshots b
            ON b.basket_total = o.total
            AND b.created_at BETWEEN o.order_placed_at - make_interval(mins => ?) AND o.order_placed_at
        WHERE o.external_id = ?::bigint AND b.ip_address = ?::inet
        ORDER BY b.created_at DESC
        LIMIT 1
        SQL;

    private const string TOTAL_ONLY_SQL = <<<'SQL'
        SELECT EXISTS (
            SELECT 1
            FROM shopwired.orders o
            JOIN checkout.basket_snapshots b
                ON b.basket_total = o.total
                AND b.created_at BETWEEN o.order_placed_at - make_interval(mins => ?) AND o.order_placed_at
            WHERE o.external_id = ?::bigint
        ) AS fits
        SQL;

    public function __construct(
        private DatabaseGateway $gateway,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MalformedStoredDataException
     */
    #[Override]
    public function find(IntId $shopwiredOrderId): ?OrderCheckoutRecordDTO
    {
        /** @var object{comments: string, has_delivery_date: bool, ip_address: ?string}|null $order */
        $order = $this->selectOne(self::ORDER_SQL, [$shopwiredOrderId->value]);

        if ($order === null) {
            return null;
        }

        $basket = $this->findBasket($shopwiredOrderId, $order->ip_address);

        return new OrderCheckoutRecordDTO(
            comments: $order->comments,
            hasDeliveryDate: $order->has_delivery_date,
            basket: $basket,
            fitsOnTotalOnly: $basket === null && $this->fitsOnTotal($shopwiredOrderId),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MalformedStoredDataException
     */
    private function findBasket(IntId $shopwiredOrderId, ?string $ipAddress): ?LoggedBasketDTO
    {
        if (\filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        /** @var object{gift_note: ?string, delivery_date: ?string, vat_relief_eligible: ?bool, vat_relief_name: ?string, vat_relief_condition: ?string, fits_another_order: bool}|null $row */
        $row = $this->selectOne(self::BASKET_SQL, [
            self::MATCH_WINDOW_MINUTES,
            self::MATCH_WINDOW_MINUTES,
            $shopwiredOrderId->value,
            $ipAddress,
        ]);

        return $row === null ? null : new LoggedBasketDTO(
            giftNote: $row->gift_note,
            deliveryDate: $row->delivery_date === null ? null : self::parseDate($row->delivery_date),
            vatRelief: new VatReliefDeclarationDTO(
                eligible: $row->vat_relief_eligible,
                name: $row->vat_relief_name,
                condition: $row->vat_relief_condition,
            ),
            fitsAnotherOrder: $row->fits_another_order,
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function fitsOnTotal(IntId $shopwiredOrderId): bool
    {
        /** @var object{fits: bool} $row */
        $row = $this->selectOne(self::TOTAL_ONLY_SQL, [self::MATCH_WINDOW_MINUTES, $shopwiredOrderId->value]);

        return $row->fits;
    }

    /**
     * @param list<int|string|null> $bindings
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function selectOne(string $sql, array $bindings): mixed
    {
        return $this->gateway->query(fn(): mixed => $this->gateway->connection()->selectOne($sql, $bindings));
    }

    /**
     * @throws MalformedStoredDataException
     */
    private static function parseDate(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (DateMalformedStringException $e) {
            throw new MalformedStoredDataException(
                source: 'checkout.basket_snapshots.delivery_date',
                reason: 'expected Y-m-d format',
                previous: $e,
            );
        }
    }
}
