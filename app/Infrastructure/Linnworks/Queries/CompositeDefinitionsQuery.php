<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\CompositeDefinitionDTO;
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
final class CompositeDefinitionRow extends Data
{
    public function __construct(
        #[MapInputName('PackStockItemId')]
        public readonly string $packStockItemId,
        #[MapInputName('ComponentStockItemId')]
        public readonly string $componentStockItemId,
        #[MapInputName('Quantity')]
        public readonly string $quantity,
    ) {}
}

/**
 * @extends AbstractLinnworksQuery<list<CompositeDefinitionDTO>>
 */
final readonly class CompositeDefinitionsQuery extends AbstractLinnworksQuery
{
    protected function buildQueryBody(): string
    {
        // intentional: grouped, because the mirror holds one row per pack and component.
        return <<<'SQL'
            SELECT
                c.pkStockItemId AS PackStockItemId,
                c.pkLinkStockItemId AS ComponentStockItemId,
                SUM(c.Quantity) AS Quantity
            FROM [Stock_ItemComposition] c
            GROUP BY c.pkStockItemId, c.pkLinkStockItemId
            SQL;
    }

    /**
     * @return list<CompositeDefinitionDTO>
     *
     * @throws InvalidApiResponseException
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        if (\count($response->results) !== $response->totalResults) {
            throw new InvalidApiResponseException('Linnworks', 'Composite definition result truncated');
        }

        return \array_map(self::mapRow(...), $response->results);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws InvalidApiResponseException
     */
    private static function mapRow(array $row): CompositeDefinitionDTO
    {
        try {
            $parsed = CompositeDefinitionRow::from($row);

            return new CompositeDefinitionDTO(
                packStockItemId: new Guid($parsed->packStockItemId),
                componentStockItemId: new Guid($parsed->componentStockItemId),
                quantity: self::parseQuantity($parsed->quantity),
            );
        } catch (CannotCreateData|InvalidArgumentException|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Composite definition row malformed', $e);
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function parseQuantity(string $quantity): float
    {
        if (!\is_numeric($quantity)) {
            throw new InvalidArgumentException('Composite definition quantity is not a number');
        }

        return (float) $quantity;
    }
}
