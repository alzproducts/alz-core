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
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use TypeError;

/**
 * Row structure for OrderReturnsQuery results.
 *
 * @internal Implementation detail of OrderReturnsQuery
 */
final class OrderReturnsRow extends Data
{
    public function __construct(
        #[MapInputName('pkReturnId')]
        public readonly string $returnId,
        #[MapInputName('fkOrderId')]
        public readonly string $orderId,
        #[MapInputName('fkOrderItemRowId')]
        public readonly ?string $orderItemRowId,
        #[MapInputName('ReturnQty')]
        public readonly string $returnQuantity,
        #[MapInputName('Scrapped')]
        public readonly string $scrapped,
        #[MapInputName('ScrapQty')]
        public readonly string $scrapQuantity,
        #[MapInputName('NewQty')]
        public readonly string $exchangeQuantity,
        #[MapInputName('fkNewOrderId')]
        public readonly ?string $exchangeOrderId,
        #[MapInputName('fkRefundRowId')]
        public readonly ?string $refundRowId,
        #[MapInputName('Actioned')]
        public readonly string $actioned,
        #[MapInputName('ActionedDate')]
        public readonly ?string $actionedDate,
        #[MapInputName('ReturnDate')]
        public readonly ?string $returnDate,
        #[MapInputName('LastDate')]
        public readonly ?string $lastDate,
        #[MapInputName('bLogicalDelete')]
        public readonly string $logicallyDeleted,
    ) {}
}

/**
 * Query Linnworks return rows, actioned or not, logically deleted included: every row, or those last changed in [from, to).
 *
 * Customer names, emails, free-text reasons, categories and return references are never selected.
 *
 * @extends AbstractLinnworksQuery<list<LinnworksOrderReturnDTO>>
 *
 * @template-pattern Query Object
 */
final readonly class OrderReturnsQuery extends AbstractLinnworksQuery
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
                orr.pkReturnId, orr.fkOrderId, orr.fkOrderItemRowId, orr.ReturnQty, orr.Scrapped, orr.ScrapQty,
                orr.NewQty, orr.fkNewOrderId, orr.fkRefundRowId, orr.Actioned, orr.ActionedDate, orr.ReturnDate,
                orr.LastDate, orr.bLogicalDelete
            FROM [Order].[OrderReturn] AS orr
            {$this->windowClause()}
            SQL;
    }

    /**
     * Map query results to return rows, failing the whole response on any malformed row.
     *
     * @return list<LinnworksOrderReturnDTO>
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
            return self::toDto(OrderReturnsRow::from($row));
        } catch (CannotCreateData|InvalidArgumentException|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Return row malformed', $e);
        }
    }

    /**
     * @throws InvalidApiResponseException When a date is malformed
     * @throws InvalidArgumentException When an id is not a uuid or the return date is absent
     */
    private static function toDto(OrderReturnsRow $row): LinnworksOrderReturnDTO
    {
        return new LinnworksOrderReturnDTO(
            returnId: (int) $row->returnId,
            orderId: new Guid($row->orderId),
            orderItemRowId: self::optionalGuid($row->orderItemRowId),
            returnQuantity: (int) $row->returnQuantity,
            isScrapped: $row->scrapped === 'True',
            scrapQuantity: (int) $row->scrapQuantity,
            exchangeQuantity: (int) $row->exchangeQuantity,
            exchangeOrderId: self::optionalGuid($row->exchangeOrderId),
            refundRowId: self::optionalGuid($row->refundRowId),
            isActioned: $row->actioned === 'True',
            actionedDate: LinnworksDateParser::parse($row->actionedDate),
            returnDate: LinnworksDateParser::parse($row->returnDate) ?? throw new InvalidArgumentException('ReturnDate absent'),
            lastDate: LinnworksDateParser::parse($row->lastDate),
            isLogicallyDeleted: $row->logicallyDeleted === 'True',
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
