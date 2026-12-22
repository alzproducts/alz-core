<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\ChannelSkuLinkDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use InvalidArgumentException;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use TypeError;

/**
 * @internal
 */
final class ChannelSkuLinkRow extends Data
{
    public function __construct(
        #[MapInputName('StockItemId')]
        public readonly string $stockItemId,
        #[MapInputName('Source')]
        public readonly string $source,
        #[MapInputName('SubSource')]
        public readonly string $subSource,
        #[MapInputName('ChannelSKU')]
        public readonly string $channelSku,
    ) {}
}

/**
 * @extends AbstractLinnworksQuery<list<ChannelSkuLinkDTO>>
 */
final readonly class ChannelSkuLinksQuery extends AbstractLinnworksQuery
{
    protected function buildQueryBody(): string
    {
        // intentional: a row with no stock item or no channel SKU links nothing.
        return <<<'SQL'
            SELECT DISTINCT
                c.fkStockItemId AS StockItemId,
                ISNULL(c.Source, '') AS Source,
                ISNULL(c.SubSource, '') AS SubSource,
                c.ChannelSKU AS ChannelSKU
            FROM [Stock_ChannelSKU] c
            WHERE c.fkStockItemId IS NOT NULL AND c.ChannelSKU <> ''
            SQL;
    }

    /**
     * @return list<ChannelSkuLinkDTO>
     *
     * @throws InvalidApiResponseException
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        if (\count($response->results) !== $response->totalResults) {
            throw new InvalidApiResponseException('Linnworks', 'Channel SKU link result truncated');
        }

        return \array_map(self::mapRow(...), $response->results);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws InvalidApiResponseException
     */
    private static function mapRow(array $row): ChannelSkuLinkDTO
    {
        try {
            $parsed = ChannelSkuLinkRow::from($row);

            return new ChannelSkuLinkDTO(
                stockItemId: new Guid($parsed->stockItemId),
                source: $parsed->source,
                subSource: $parsed->subSource,
                channelSku: $parsed->channelSku,
            );
        } catch (CannotCreateData|InvalidArgumentException|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Channel SKU link row malformed', $e);
        }
    }
}
