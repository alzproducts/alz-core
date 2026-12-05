<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

/**
 * @internal
 */
final class CompositeStockItemFlagRow extends Data
{
    public function __construct(
        #[MapInputName('pkStockItemID')]
        public readonly string $stockItemId,
    ) {}
}

/**
 * @extends AbstractLinnworksQuery<list<Guid>>
 */
final readonly class CompositeStockItemFlagsQuery extends AbstractLinnworksQuery
{
    protected function buildQueryBody(): string
    {
        return <<<'SQL'
            SELECT s.pkStockItemID
            FROM [StockItem] s
            WHERE s.IsArchived = 0
              AND s.ItemNumber IS NOT NULL
              AND s.ItemNumber <> ''
              AND s.bContainsComposites = 1
            ORDER BY s.pkStockItemID
            SQL;
    }

    /**
     * @return list<Guid>
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        return \array_map(
            static fn(array $row): Guid => Guid::fromTrusted(
                CompositeStockItemFlagRow::from($row)->stockItemId,
            ),
            $response->results,
        );
    }
}
