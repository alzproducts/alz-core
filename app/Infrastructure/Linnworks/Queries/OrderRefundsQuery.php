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
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use TypeError;

/**
 * Row structure for OrderRefundsQuery results, one property per selected column.
 *
 * @internal Implementation detail of OrderRefundsQuery
 */
final class OrderRefundsRow extends Data
{
    public function __construct(
        public readonly string $pkRefundRowId,
        public readonly string $fkOrderId,
        public readonly ?string $Reason,
        public readonly ?string $Amount,
        public readonly string $fkBankId,
        public readonly ?string $fkOrderItemId,
        public readonly string $Actioned,
        public readonly string $AccountingExported,
        public readonly string $CreateDate,
        public readonly ?string $RefundReference,
        public readonly ?string $CancellationQuantity,
        public readonly ?string $fkOrderItemReturnId,
        public readonly ?string $ActionDate,
        public readonly ?string $RefundStatus,
        public readonly ?string $ChannelReason,
        public readonly ?string $ChannelReasonSec,
        public readonly string $RetryCount,
        public readonly ?string $IsShippingRefund,
        public readonly ?string $IsAdditionalRefund,
        public readonly string $IsChannelInitiated,
        public readonly ?string $SubStatusTag,
        public readonly ?string $fkRefundHeaderId,
        public readonly string $RefundedUnit,
        public readonly ?string $Internal,
        public readonly ?string $IgnoredValidation,
        public readonly ?string $ReasonCategory,
        public readonly ?string $InsufficientRefundTag,
        public readonly ?string $InsufficientRefundNote,
        public readonly ?string $HeaderActioned,
    ) {}
}

/**
 * Query every column of Linnworks' `[Order_Refund]`, with each row's header actioned flag: every row, or those created
 * or actioned in [from, to).
 *
 * `[Order_Refund]` has no last-modified column, so a window matches either of its two dates.
 *
 * @extends AbstractLinnworksQuery<list<LinnworksOrderRefundDTO>>
 *
 * @template-pattern Query Object
 */
final readonly class OrderRefundsQuery extends AbstractLinnworksQuery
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
                orf.pkRefundRowId, orf.fkOrderId, orf.Reason, orf.Amount, orf.fkBankId, orf.fkOrderItemId, orf.Actioned,
                orf.AccountingExported, orf.CreateDate, orf.RefundReference, orf.CancellationQuantity,
                orf.fkOrderItemReturnId, orf.ActionDate, orf.RefundStatus, orf.ChannelReason, orf.ChannelReasonSec,
                orf.RetryCount, orf.IsShippingRefund, orf.IsAdditionalRefund, orf.IsChannelInitiated, orf.SubStatusTag,
                orf.fkRefundHeaderId, orf.RefundedUnit, orf.Internal, orf.IgnoredValidation, orf.ReasonCategory,
                orf.InsufficientRefundTag, orf.InsufficientRefundNote, orh.Actioned AS HeaderActioned
            FROM [Order_Refund] AS orf
            LEFT JOIN [Order].[Order_Refund_Header] AS orh ON orh.pkRefundHeaderId = orf.fkRefundHeaderId
            {$this->windowClause()}
            SQL;
    }

    /**
     * Map query results to refund rows, failing the whole response on any malformed row or a truncated result.
     *
     * @return list<LinnworksOrderRefundDTO>
     *
     * @throws InvalidApiResponseException When any row is malformed or the result holds fewer rows than its total
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        if (\count($response->results) !== $response->totalResults) {
            throw new InvalidApiResponseException('Linnworks', 'Refund result truncated');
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
            return self::toDomain(OrderRefundsRow::from($row));
        } catch (CannotCreateData|InvalidArgumentException|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Refund row malformed', $e);
        }
    }

    /**
     * @throws InvalidApiResponseException When a date is malformed
     * @throws InvalidArgumentException When an id is not a uuid or a required date is absent
     */
    private static function toDomain(OrderRefundsRow $row): LinnworksOrderRefundDTO
    {
        return new LinnworksOrderRefundDTO(
            pkRefundRowId: self::guid($row->pkRefundRowId),
            fkOrderId: self::guid($row->fkOrderId),
            reason: $row->Reason,
            amount: $row->Amount,
            fkBankId: self::guid($row->fkBankId),
            fkOrderItemId: self::optionalGuid($row->fkOrderItemId),
            actioned: $row->Actioned === 'True',
            accountingExported: $row->AccountingExported === 'True',
            createDate: self::date($row->CreateDate),
            refundReference: $row->RefundReference,
            cancellationQuantity: self::optionalInt($row->CancellationQuantity),
            fkOrderItemReturnId: self::optionalGuid($row->fkOrderItemReturnId),
            actionDate: LinnworksDateParser::parse($row->ActionDate),
            refundStatus: $row->RefundStatus,
            channelReason: $row->ChannelReason,
            channelReasonSec: $row->ChannelReasonSec,
            retryCount: (int) $row->RetryCount,
            isShippingRefund: self::optionalBool($row->IsShippingRefund),
            isAdditionalRefund: self::optionalBool($row->IsAdditionalRefund),
            isChannelInitiated: $row->IsChannelInitiated === 'True',
            subStatusTag: $row->SubStatusTag,
            fkRefundHeaderId: self::optionalInt($row->fkRefundHeaderId),
            refundedUnit: (int) $row->RefundedUnit,
            internal: self::optionalBool($row->Internal),
            ignoredValidation: self::optionalBool($row->IgnoredValidation),
            reasonCategory: $row->ReasonCategory,
            insufficientRefundTag: $row->InsufficientRefundTag,
            insufficientRefundNote: $row->InsufficientRefundNote,
            headerActioned: self::optionalBool($row->HeaderActioned),
        );
    }

    /**
     * @throws InvalidArgumentException When the value is not a uuid
     */
    private static function guid(string $value): string
    {
        return new Guid($value)->value;
    }

    /**
     * @throws InvalidArgumentException When a present value is not a uuid
     */
    private static function optionalGuid(?string $value): ?string
    {
        return $value === null || $value === '' ? null : self::guid($value);
    }

    private static function optionalInt(?string $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private static function optionalBool(?string $value): ?bool
    {
        return $value === null || $value === '' ? null : $value === 'True';
    }

    /**
     * @throws InvalidApiResponseException When the date is malformed
     * @throws InvalidArgumentException When the date is absent
     */
    private static function date(string $value): DateTimeImmutable
    {
        return LinnworksDateParser::parse($value) ?? throw new InvalidArgumentException('Required date absent');
    }
}
