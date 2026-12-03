<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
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
 * Row structure for ActionedOrderReturnsQuery results.
 *
 * @internal Implementation detail of ActionedOrderReturnsQuery
 */
final class ActionedOrderReturnsRow extends Data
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
        #[MapInputName('ActionedDate')]
        public readonly ?string $actionedDate,
        #[MapInputName('Actioned')]
        public readonly string $actioned,
    ) {}
}

/**
 * Query the actioned return rows, windowed on their actioned date.
 *
 * Customer names, emails, free-text reasons, categories and return references are never selected.
 *
 * @extends AbstractLinnworksQuery<list<LinnworksOrderReturnDTO>>
 *
 * @template-pattern Query Object
 */
final readonly class ActionedOrderReturnsQuery extends AbstractLinnworksQuery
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
                orr.pkReturnId, orr.fkOrderId, orr.fkOrderItemRowId, orr.ReturnQty, orr.Scrapped, orr.ScrapQty,
                orr.NewQty, orr.fkNewOrderId, orr.fkRefundRowId, orr.ActionedDate, orr.Actioned
            FROM [Order].[OrderReturn] AS orr
            WHERE orr.Actioned = 'TRUE'
                AND orr.ActionedDate >= {$from} AND orr.ActionedDate < {$to}
            SQL;
    }

    /**
     * Map query results to actioned returns, dropping any unactioned row.
     *
     * @return list<LinnworksOrderReturnDTO>
     *
     * @throws InvalidApiResponseException When any row is malformed
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        $returns = [];

        foreach ($response->results as $row) {
            $parsed = self::parseRow($row);

            if ($parsed->actioned === 'True') {
                $returns[] = self::toDto($parsed);
            }
        }

        return $returns;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws InvalidApiResponseException
     */
    private static function parseRow(array $row): ActionedOrderReturnsRow
    {
        try {
            return ActionedOrderReturnsRow::from($row);
        } catch (CannotCreateData|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Return row malformed', $e);
        }
    }

    /**
     * @throws InvalidApiResponseException
     */
    private static function toDto(ActionedOrderReturnsRow $row): LinnworksOrderReturnDTO
    {
        return new LinnworksOrderReturnDTO(
            returnId: LinnworksSqlValueParser::integer($row->returnId),
            orderId: LinnworksSqlValueParser::guid($row->orderId),
            orderItemRowId: LinnworksSqlValueParser::optionalGuid($row->orderItemRowId),
            returnQuantity: LinnworksSqlValueParser::integer($row->returnQuantity),
            isScrapped: $row->scrapped === 'True',
            scrapQuantity: LinnworksSqlValueParser::integer($row->scrapQuantity),
            exchangeQuantity: LinnworksSqlValueParser::integer($row->exchangeQuantity),
            exchangeOrderId: LinnworksSqlValueParser::optionalGuid($row->exchangeOrderId),
            refundRowId: LinnworksSqlValueParser::optionalId($row->refundRowId),
            actionedDate: LinnworksSqlValueParser::requiredDate($row->actionedDate),
        );
    }
}
