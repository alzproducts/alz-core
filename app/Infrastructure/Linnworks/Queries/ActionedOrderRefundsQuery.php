<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use App\Infrastructure\Linnworks\Support\LinnworksSqlValueParser;
use App\Infrastructure\Linnworks\Support\SqlQueryBuilder;
use DateTimeImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use TypeError;

/**
 * Row structure for ActionedOrderRefundsQuery results.
 *
 * @internal Implementation detail of ActionedOrderRefundsQuery
 */
final class ActionedOrderRefundsRow extends Data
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
        #[MapInputName('Amount')]
        public readonly string $amount,
        #[MapInputName('ActionDate')]
        public readonly string $actionDate,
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
 * Query the refund rows actioned under an actioned refund header, windowed on the row's action date.
 *
 * The window follows `ActionDate`, never `CreateDate`: a refund is created pending and actioned later.
 * Customer names, emails and free-text reasons are never selected.
 *
 * @extends AbstractLinnworksQuery<list<LinnworksOrderRefundDTO>>
 *
 * @template-pattern Query Object
 */
final readonly class ActionedOrderRefundsQuery extends AbstractLinnworksQuery
{
    public function __construct(
        private DateTimeImmutable $from,
        private DateTimeImmutable $to,
    ) {}

    protected function buildQueryBody(): string
    {
        $from = SqlQueryBuilder::escapeString($this->from->format('Y-m-d H:i:s'));
        $to = SqlQueryBuilder::escapeString($this->to->format('Y-m-d H:i:s'));

        return <<<SQL
            SELECT
                orf.pkRefundRowId, orf.fkRefundHeaderId, orf.fkOrderId, orf.fkOrderItemId, orf.Amount, orf.ActionDate,
                orf.RefundStatus, orf.CancellationQuantity, orf.IsShippingRefund, orf.IsAdditionalRefund,
                orf.Actioned, orh.Actioned AS HeaderActioned
            FROM [Order_Refund] AS orf
            INNER JOIN [Order].[Order_Refund_Header] AS orh ON orh.pkRefundHeaderId = orf.fkRefundHeaderId
            WHERE orf.Actioned = 'TRUE' AND orh.Actioned = 'TRUE'
                AND orf.ActionDate >= {$from} AND orf.ActionDate < {$to}
            SQL;
    }

    /**
     * Map query results to actioned refunds, dropping any row it or its header leaves unactioned.
     *
     * @return list<LinnworksOrderRefundDTO>
     *
     * @throws InvalidApiResponseException When any row is malformed
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        $refunds = [];

        foreach ($response->results as $row) {
            $parsed = self::parseRow($row);

            if ($parsed->actioned === 'True' && $parsed->headerActioned === 'True') {
                $refunds[] = self::toDto($parsed);
            }
        }

        return $refunds;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws InvalidApiResponseException
     */
    private static function parseRow(array $row): ActionedOrderRefundsRow
    {
        try {
            return ActionedOrderRefundsRow::from($row);
        } catch (CannotCreateData|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Refund row malformed', $e);
        }
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function toDto(ActionedOrderRefundsRow $row): LinnworksOrderRefundDTO
    {
        return new LinnworksOrderRefundDTO(
            refundRowId: $row->refundRowId,
            refundHeaderId: $row->refundHeaderId,
            orderId: LinnworksSqlValueParser::guid($row->orderId),
            orderItemRowId: LinnworksSqlValueParser::optionalGuid($row->orderItemRowId),
            amount: LinnworksSqlValueParser::decimal($row->amount),
            actionDate: LinnworksSqlValueParser::requiredDate($row->actionDate),
            refundStatus: LinnworksSqlValueParser::integer($row->refundStatus),
            cancellationQuantity: LinnworksSqlValueParser::integer($row->cancellationQuantity),
            isShippingRefund: $row->isShippingRefund === 'True',
            isAdditionalRefund: $row->isAdditionalRefund === 'True',
        );
    }
}
