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
 * @internal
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
 * @extends AbstractLinnworksQuery<list<LinnworksOrderReturnDTO>>
 */
final readonly class OrderReturnsQuery extends AbstractLinnworksQuery
{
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
     * @return list<LinnworksOrderReturnDTO>
     *
     * @throws InvalidApiResponseException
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
     * @throws InvalidApiResponseException
     * @throws InvalidArgumentException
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
     * @throws InvalidArgumentException
     */
    private static function guid(string $value): string
    {
        return new Guid($value)->value;
    }

    /**
     * @throws InvalidArgumentException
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
     * @throws InvalidApiResponseException
     * @throws InvalidArgumentException
     */
    private static function date(string $value): DateTimeImmutable
    {
        return LinnworksDateParser::parse($value) ?? throw new InvalidArgumentException('Required date absent');
    }
}
