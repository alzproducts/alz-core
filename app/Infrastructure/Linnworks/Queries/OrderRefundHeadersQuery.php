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
 * @internal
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
 * @extends AbstractLinnworksQuery<list<LinnworksOrderRefundHeaderDTO>>
 */
final readonly class OrderRefundHeadersQuery extends AbstractLinnworksQuery
{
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
     * @return list<LinnworksOrderRefundHeaderDTO>
     *
     * @throws InvalidApiResponseException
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
     * @throws InvalidApiResponseException
     * @throws InvalidArgumentException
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
