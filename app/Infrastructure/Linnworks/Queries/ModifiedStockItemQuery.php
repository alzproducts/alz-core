<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\ModifiedStockItemDTO;
use App\Application\Linnworks\DTOs\ModifiedStockItemsPageDTO;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use App\Infrastructure\Linnworks\Support\SqlQueryBuilder;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

/**
 * @internal
 */
final class ModifiedStockItemRow extends Data
{
    public function __construct(
        #[MapInputName('pkStockItemID')]
        public readonly string $stockItemId,
        #[MapInputName('ModifiedDate')]
        public readonly string $modifiedDate,
    ) {}

    public function toDomain(): ModifiedStockItemDTO
    {
        return new ModifiedStockItemDTO(
            stockItemId: Guid::fromTrusted($this->stockItemId),
            modifiedDate: CarbonImmutable::parse($this->modifiedDate),
        );
    }
}

/**
 * @extends AbstractLinnworksQuery<ModifiedStockItemsPageDTO>
 */
final readonly class ModifiedStockItemQuery extends AbstractLinnworksQuery
{
    public const int LIMIT = 500;

    public function __construct(
        private DateTimeImmutable $since,
    ) {}

    protected function buildQueryBody(): string
    {
        $escapedDate = SqlQueryBuilder::escapeString($this->since->format('Y-m-d H:i:s.v'));
        $limit = self::LIMIT;

        return <<<SQL
            SELECT TOP {$limit} pkStockItemID, CAST(ModifiedDate AS DATETIME2(0)) AS 'ModifiedDate'
            FROM [StockItem]
            WHERE CAST(ModifiedDate AS DATETIME2(0)) > {$escapedDate}
            ORDER BY ModifiedDate ASC
            SQL;
    }

    public function mapResponse(SqlQueryResponse $response): ModifiedStockItemsPageDTO
    {
        $items = \array_map(
            static fn(array $row): ModifiedStockItemDTO => ModifiedStockItemRow::from($row)->toDomain(),
            $response->results,
        );

        return new ModifiedStockItemsPageDTO($items, truncated: \count($items) >= self::LIMIT);
    }
}
