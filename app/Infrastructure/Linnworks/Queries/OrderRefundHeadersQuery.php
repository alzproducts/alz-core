<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\LinnworksOrderRefundHeaderDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use App\Infrastructure\Linnworks\Support\LinnworksDateParser;
use App\Infrastructure\Linnworks\Support\SqlQueryBuilder;
use DateTimeImmutable;
use InvalidArgumentException;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use TypeError;

/**
 * Row structure for OrderRefundHeadersQuery results, one property per selected column.
 *
 * @internal Implementation detail of OrderRefundHeadersQuery
 */
final class OrderRefundHeadersRow extends Data
{
    public function __construct(
        public readonly string $pkRefundHeaderId,
        public readonly string $fkOrderId,
        public readonly string $CreatedDate,
        public readonly ?string $LastActionedDate,
        public readonly string $NumOrderId,
        public readonly string $OrderSource,
        public readonly string $OrderSubSource,
        public readonly string $Status,
        public readonly ?string $SubStatus,
        public readonly ?string $ExternalReference,
        public readonly string $Actioned,
        public readonly ?string $Amount,
        public readonly ?string $Currency,
        public readonly ?string $ChannelInitiated,
    ) {}
}

/**
 * Query every column of Linnworks' `[Order].[Order_Refund_Header]`: every row, or those created or last actioned in
 * [from, to).
 *
 * @extends AbstractLinnworksQuery<list<LinnworksOrderRefundHeaderDTO>>
 *
 * @template-pattern Query Object
 */
final readonly class OrderRefundHeadersQuery extends AbstractLinnworksQuery
{
    /**
     * Pass both dates for a window, or neither for every row.
     */
    public function __construct(
        private ?DateTimeImmutable $from = null,
        private ?DateTimeImmutable $to = null,
    ) {}

    protected function buildQueryBody(): string
    {
        return <<<SQL
            SELECT
                orh.pkRefundHeaderId, orh.fkOrderId, orh.CreatedDate, orh.LastActionedDate, orh.NumOrderId,
                orh.OrderSource, orh.OrderSubSource, orh.Status, orh.SubStatus, orh.ExternalReference, orh.Actioned,
                orh.Amount, orh.Currency, orh.ChannelInitiated
            FROM [Order].[Order_Refund_Header] AS orh
            {$this->windowClause()}
            SQL;
    }

    /**
     * Map query results to refund header rows, failing the whole response on any malformed row or a truncated result.
     *
     * @return list<LinnworksOrderRefundHeaderDTO>
     *
     * @throws InvalidApiResponseException When any row is malformed or the result holds fewer rows than its total
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        if (\count($response->results) !== $response->totalResults) {
            throw new InvalidApiResponseException('Linnworks', 'Refund header result truncated');
        }

        return \array_map(self::mapRow(...), $response->results);
    }

    private function windowClause(): string
    {
        if ($this->from === null || $this->to === null) {
            return '';
        }

        $from = SqlQueryBuilder::escapeString($this->from->format('Y-m-d H:i:s'));
        $to = SqlQueryBuilder::escapeString($this->to->format('Y-m-d H:i:s'));

        return "WHERE (orh.CreatedDate >= {$from} AND orh.CreatedDate < {$to})"
            . " OR (orh.LastActionedDate >= {$from} AND orh.LastActionedDate < {$to})";
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws InvalidApiResponseException
     */
    private static function mapRow(array $row): LinnworksOrderRefundHeaderDTO
    {
        try {
            return self::toDomain(OrderRefundHeadersRow::from($row));
        } catch (CannotCreateData|InvalidArgumentException|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Refund header row malformed', $e);
        }
    }

    /**
     * @throws InvalidApiResponseException When a date is malformed
     * @throws InvalidArgumentException When the order id is not a uuid or the created date is absent
     */
    private static function toDomain(OrderRefundHeadersRow $row): LinnworksOrderRefundHeaderDTO
    {
        return new LinnworksOrderRefundHeaderDTO(
            pkRefundHeaderId: (int) $row->pkRefundHeaderId,
            fkOrderId: new Guid($row->fkOrderId)->value,
            createdDate: LinnworksDateParser::parse($row->CreatedDate)
                ?? throw new InvalidArgumentException('CreatedDate absent'),
            lastActionedDate: LinnworksDateParser::parse($row->LastActionedDate),
            numOrderId: (int) $row->NumOrderId,
            orderSource: $row->OrderSource,
            orderSubSource: $row->OrderSubSource,
            status: (int) $row->Status,
            subStatus: $row->SubStatus,
            externalReference: $row->ExternalReference,
            actioned: $row->Actioned === 'True',
            amount: $row->Amount,
            currency: $row->Currency,
            channelInitiated: $row->ChannelInitiated === null || $row->ChannelInitiated === ''
                ? null
                : $row->ChannelInitiated === 'True',
        );
    }
}
