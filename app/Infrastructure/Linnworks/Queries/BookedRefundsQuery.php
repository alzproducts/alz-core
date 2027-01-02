<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\OrderRefund\DTOs\LinnworksRefundDTO;
use App\Application\OrderRefund\DTOs\LinnworksRefundLineDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use App\Infrastructure\Linnworks\Support\LinnworksDateParser;
use App\Infrastructure\Linnworks\Support\SqlQueryBuilder;
use InvalidArgumentException;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use TypeError;

/**
 * @internal
 */
final class BookedRefundsRow extends Data
{
    public function __construct(
        public readonly string $pkRefundHeaderId,
        public readonly string $fkOrderId,
        public readonly string $CreatedDate,
        public readonly string $Actioned,
        public readonly ?string $HeaderAmount,
        public readonly ?string $LineAmount,
        public readonly ?string $IsShippingRefund,
        public readonly ?string $fkOrderItemId,
    ) {}
}

/**
 * Refunds with their lines, one row per line.
 *
 * @extends AbstractLinnworksQuery<list<LinnworksRefundDTO>>
 */
final readonly class BookedRefundsQuery extends AbstractLinnworksQuery
{
    private const string SHOPWIRED_SOURCE = 'SHOPWIRED';

    private function __construct(
        private string $condition,
    ) {}

    public static function notYetMade(): self
    {
        return new self('orh.Actioned = 0 AND orh.OrderSource = ' . SqlQueryBuilder::escapeString(self::SHOPWIRED_SOURCE));
    }

    public static function withId(int $refundId): self
    {
        return new self("orh.pkRefundHeaderId = {$refundId}");
    }

    public static function onOrder(Guid $orderId): self
    {
        return new self('orh.fkOrderId = ' . SqlQueryBuilder::escapeString($orderId->value));
    }

    protected function buildQueryBody(): string
    {
        return <<<SQL
            SELECT
                orh.pkRefundHeaderId, orh.fkOrderId, orh.CreatedDate, orh.Actioned, orh.Amount AS HeaderAmount,
                orf.Amount AS LineAmount, orf.IsShippingRefund, orf.fkOrderItemId
            FROM [Order].[Order_Refund_Header] AS orh
            LEFT JOIN [Order_Refund] AS orf ON orf.fkRefundHeaderId = orh.pkRefundHeaderId
            WHERE {$this->condition}
            ORDER BY orh.CreatedDate DESC, orh.pkRefundHeaderId DESC
            SQL;
    }

    /**
     * @return list<LinnworksRefundDTO>
     *
     * @throws InvalidApiResponseException
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        if (\count($response->results) !== $response->totalResults) {
            throw new InvalidApiResponseException('Linnworks', 'Booked refund result truncated');
        }

        try {
            $rows = [];
            foreach ($response->results as $result) {
                $row = BookedRefundsRow::from($result);
                $rows[$row->pkRefundHeaderId][] = $row;
            }

            return \array_values(\array_map(self::refund(...), $rows));
        } catch (CannotCreateData|InvalidArgumentException|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Booked refund row malformed', $e);
        }
    }

    /**
     * @param non-empty-list<BookedRefundsRow> $rows
     *
     * @throws InvalidApiResponseException
     * @throws InvalidArgumentException
     */
    private static function refund(array $rows): LinnworksRefundDTO
    {
        $header = $rows[0];

        return new LinnworksRefundDTO(
            id: (int) $header->pkRefundHeaderId,
            orderId: new Guid($header->fkOrderId),
            createdAt: LinnworksDateParser::parse($header->CreatedDate) ?? throw new InvalidArgumentException('CreatedDate absent'),
            actioned: $header->Actioned === 'True',
            headerAmount: self::amount($header->HeaderAmount),
            lines: \array_values(\array_filter(\array_map(self::line(...), $rows), static fn(?LinnworksRefundLineDTO $line): bool => $line !== null)),
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function line(BookedRefundsRow $row): ?LinnworksRefundLineDTO
    {
        $amount = self::amount($row->LineAmount);

        return $amount === null ? null : new LinnworksRefundLineDTO(
            amount: $amount,
            isShipping: $row->IsShippingRefund === 'True',
            orderItemId: $row->fkOrderItemId === null || $row->fkOrderItemId === '' ? null : new Guid($row->fkOrderItemId),
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function amount(?string $pounds): ?PenceAmount
    {
        return $pounds === null || $pounds === '' ? null : PenceAmount::fromDecimal($pounds);
    }
}
