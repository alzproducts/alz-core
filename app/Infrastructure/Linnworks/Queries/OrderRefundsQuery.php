<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use App\Infrastructure\Linnworks\Support\LinnworksDateParser;
use App\Infrastructure\Linnworks\Support\SqlQueryBuilder;
use DateTimeImmutable;
use InvalidArgumentException;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use TypeError;

/**
 * Row structure for OrderRefundsQuery results.
 *
 * @internal Implementation detail of OrderRefundsQuery
 */
final class OrderRefundsRow extends Data
{
    public function __construct(
        #[MapInputName('pkRefundRowId')]
        public readonly string $refundRowId,
        #[MapInputName('fkRefundHeaderId')]
        public readonly string $refundHeaderId,
        #[MapInputName('fkOrderId')]
        public readonly string $orderId,
        #[MapInputName('fkOrderItemId')]
        public readonly ?string $orderItemRowId,
        #[MapInputName('fkOrderItemReturnId')]
        public readonly ?string $orderItemReturnId,
        #[MapInputName('Amount')]
        public readonly string $amount,
        #[MapInputName('CreateDate')]
        public readonly ?string $createDate,
        #[MapInputName('ActionDate')]
        public readonly ?string $actionDate,
        #[MapInputName('RefundStatus')]
        public readonly string $refundStatus,
        #[MapInputName('CancellationQuantity')]
        public readonly string $cancellationQuantity,
        #[MapInputName('IsShippingRefund')]
        public readonly string $isShippingRefund,
        #[MapInputName('IsAdditionalRefund')]
        public readonly string $isAdditionalRefund,
        #[MapInputName('Actioned')]
        public readonly string $actioned,
        #[MapInputName('HeaderActioned')]
        public readonly string $headerActioned,
    ) {}
}

/**
 * Query Linnworks refund rows of every kind, actioned or not: every row, or those created or actioned in [from, to).
 *
 * `[Order_Refund]` has no last-modified column, so a window matches either of its two dates.
 * Customer names, emails and free-text reasons are never selected.
 *
 * @extends AbstractLinnworksQuery<list<LinnworksOrderRefundDTO>>
 *
 * @template-pattern Query Object
 */
final readonly class OrderRefundsQuery extends AbstractLinnworksQuery
{
    private const string NIL_GUID = '00000000-0000-0000-0000-000000000000';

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
                orf.pkRefundRowId, orf.fkRefundHeaderId, orf.fkOrderId, orf.fkOrderItemId, orf.fkOrderItemReturnId,
                orf.Amount, orf.CreateDate, orf.ActionDate, orf.RefundStatus, orf.CancellationQuantity,
                orf.IsShippingRefund, orf.IsAdditionalRefund, orf.Actioned, orh.Actioned AS HeaderActioned
            FROM [Order_Refund] AS orf
            INNER JOIN [Order].[Order_Refund_Header] AS orh ON orh.pkRefundHeaderId = orf.fkRefundHeaderId
            {$this->windowClause()}
            SQL;
    }

    /**
     * Map query results to refund rows, failing the whole response on any malformed row.
     *
     * @return list<LinnworksOrderRefundDTO>
     *
     * @throws InvalidApiResponseException When any row is malformed
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        return \array_map(self::mapRow(...), $response->results);
    }

    private function windowClause(): string
    {
        if ($this->from === null || $this->to === null) {
            return '';
        }

        $from = SqlQueryBuilder::escapeString($this->from->format('Y-m-d H:i:s'));
        $to = SqlQueryBuilder::escapeString($this->to->format('Y-m-d H:i:s'));

        return "WHERE (orf.CreateDate >= {$from} AND orf.CreateDate < {$to})"
            . " OR (orf.ActionDate >= {$from} AND orf.ActionDate < {$to})";
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws InvalidApiResponseException
     */
    private static function mapRow(array $row): LinnworksOrderRefundDTO
    {
        try {
            return self::toDto(OrderRefundsRow::from($row));
        } catch (CannotCreateData|InvalidArgumentException|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Refund row malformed', $e);
        }
    }

    /**
     * @throws InvalidApiResponseException When a date is malformed
     * @throws InvalidArgumentException When an id is not a uuid or the create date is absent
     */
    private static function toDto(OrderRefundsRow $row): LinnworksOrderRefundDTO
    {
        return new LinnworksOrderRefundDTO(
            refundRowId: new Guid($row->refundRowId),
            refundHeaderId: (int) $row->refundHeaderId,
            orderId: new Guid($row->orderId),
            orderItemRowId: self::optionalGuid($row->orderItemRowId),
            orderItemReturnId: self::optionalGuid($row->orderItemReturnId),
            amount: $row->amount,
            createDate: LinnworksDateParser::parse($row->createDate) ?? throw new InvalidArgumentException('CreateDate absent'),
            actionDate: LinnworksDateParser::parse($row->actionDate),
            refundStatus: (int) $row->refundStatus,
            cancellationQuantity: (int) $row->cancellationQuantity,
            isShippingRefund: $row->isShippingRefund === 'True',
            isAdditionalRefund: $row->isAdditionalRefund === 'True',
            isActioned: $row->actioned === 'True',
            isHeaderActioned: $row->headerActioned === 'True',
        );
    }

    /**
     * Linnworks marks an absent link with null, an empty string or the nil GUID.
     *
     * @throws InvalidArgumentException When a present value is not a uuid
     */
    private static function optionalGuid(?string $value): ?Guid
    {
        return \in_array($value, [null, '', self::NIL_GUID], true) ? null : new Guid($value);
    }
}
