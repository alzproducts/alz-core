<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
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
 * Row structure for OrderReturnsQuery results, one property per selected column.
 *
 * @internal Implementation detail of OrderReturnsQuery
 */
final class OrderReturnsRow extends Data
{
    public function __construct(
        public readonly string $pkReturnId,
        public readonly string $RowType,
        public readonly string $ReturnReference,
        public readonly string $fkOrderID,
        public readonly ?string $fkOrderItemRowId,
        public readonly ?string $ChannelReason,
        public readonly ?string $ChannelReasonSec,
        public readonly string $Reason,
        public readonly string $Category,
        public readonly string $ReturnQty,
        public readonly ?string $fkReturnLocationId,
        public readonly string $Scrapped,
        public readonly ?string $ScrapQty,
        public readonly string $LastDate,
        public readonly ?string $fkNewOrderId,
        public readonly ?string $fkNewOrderItemRowId,
        public readonly ?string $fkNewStockItemId,
        public readonly ?string $NewQty,
        public readonly ?string $PendingRefundAmount,
        public readonly ?string $AdditionalCost,
        public readonly ?string $fkRefundRowId,
        public readonly string $ReturnDate,
        public readonly string $bLogicalDelete,
        public readonly ?string $fkOrderItemBatchId,
        public readonly string $RMAHeaderId,
        public readonly string $StatusHeader,
        public readonly ?string $StatusTag,
        public readonly string $Actioned,
        public readonly ?string $ActionedDate,
        public readonly ?string $DespatchLocationId,
        public readonly ?string $BatchInventoryId,
        public readonly ?string $LastState,
        public readonly ?string $BinrackOverride,
    ) {}
}

/**
 * Query every column of Linnworks' `[Order].[OrderReturn]`: every row, or those last changed in [from, to).
 *
 * @extends AbstractLinnworksQuery<list<LinnworksOrderReturnDTO>>
 *
 * @template-pattern Query Object
 */
final readonly class OrderReturnsQuery extends AbstractLinnworksQuery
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
                orr.pkReturnId, orr.RowType, orr.ReturnReference, orr.fkOrderID, orr.fkOrderItemRowId, orr.ChannelReason,
                orr.ChannelReasonSec, orr.Reason, orr.Category, orr.ReturnQty, orr.fkReturnLocationId, orr.Scrapped,
                orr.ScrapQty, orr.LastDate, orr.fkNewOrderId, orr.fkNewOrderItemRowId, orr.fkNewStockItemId, orr.NewQty,
                orr.PendingRefundAmount, orr.AdditionalCost, orr.fkRefundRowId, orr.ReturnDate, orr.bLogicalDelete,
                orr.fkOrderItemBatchId, orr.RMAHeaderId, orr.StatusHeader, orr.StatusTag, orr.Actioned, orr.ActionedDate,
                orr.DespatchLocationId, orr.BatchInventoryId, orr.LastState, orr.BinrackOverride
            FROM [Order].[OrderReturn] AS orr
            {$this->windowClause()}
            SQL;
    }

    /**
     * Map query results to return rows, failing the whole response on any malformed row or a truncated result.
     *
     * @return list<LinnworksOrderReturnDTO>
     *
     * @throws InvalidApiResponseException When any row is malformed or the result holds fewer rows than its total
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        if (\count($response->results) !== $response->totalResults) {
            throw new InvalidApiResponseException('Linnworks', 'Return result truncated');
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

        return "WHERE orr.LastDate >= {$from} AND orr.LastDate < {$to}";
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws InvalidApiResponseException
     */
    private static function mapRow(array $row): LinnworksOrderReturnDTO
    {
        try {
            return self::toDomain(OrderReturnsRow::from($row));
        } catch (CannotCreateData|InvalidArgumentException|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Return row malformed', $e);
        }
    }

    /**
     * @throws InvalidApiResponseException When a date is malformed
     * @throws InvalidArgumentException When an id is not a uuid or a required date is absent
     */
    private static function toDomain(OrderReturnsRow $row): LinnworksOrderReturnDTO
    {
        return new LinnworksOrderReturnDTO(
            pkReturnId: (int) $row->pkReturnId,
            rowType: $row->RowType,
            returnReference: $row->ReturnReference,
            fkOrderId: self::guid($row->fkOrderID),
            fkOrderItemRowId: self::optionalGuid($row->fkOrderItemRowId),
            channelReason: $row->ChannelReason,
            channelReasonSec: $row->ChannelReasonSec,
            reason: $row->Reason,
            category: $row->Category,
            returnQty: (int) $row->ReturnQty,
            fkReturnLocationId: self::optionalGuid($row->fkReturnLocationId),
            scrapped: $row->Scrapped === 'True',
            scrapQty: self::optionalInt($row->ScrapQty),
            lastDate: self::date($row->LastDate),
            fkNewOrderId: self::optionalGuid($row->fkNewOrderId),
            fkNewOrderItemRowId: self::optionalGuid($row->fkNewOrderItemRowId),
            fkNewStockItemId: self::optionalGuid($row->fkNewStockItemId),
            newQty: self::optionalInt($row->NewQty),
            pendingRefundAmount: self::optionalFloat($row->PendingRefundAmount),
            additionalCost: self::optionalFloat($row->AdditionalCost),
            fkRefundRowId: self::optionalGuid($row->fkRefundRowId),
            returnDate: self::date($row->ReturnDate),
            bLogicalDelete: $row->bLogicalDelete === 'True',
            fkOrderItemBatchId: self::optionalInt($row->fkOrderItemBatchId),
            rmaHeaderId: (int) $row->RMAHeaderId,
            statusHeader: (int) $row->StatusHeader,
            statusTag: $row->StatusTag,
            actioned: $row->Actioned === 'True',
            actionedDate: LinnworksDateParser::parse($row->ActionedDate),
            despatchLocationId: self::optionalGuid($row->DespatchLocationId),
            batchInventoryId: self::optionalInt($row->BatchInventoryId),
            lastState: $row->LastState,
            binrackOverride: $row->BinrackOverride,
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

    private static function optionalFloat(?string $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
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
