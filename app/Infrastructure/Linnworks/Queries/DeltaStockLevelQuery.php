<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Inventory\DTOs\StockLevelDeltaBatchDTO;
use App\Application\Inventory\DTOs\StockLevelDeltaDTO;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use App\Infrastructure\Linnworks\Responses\StockLevelLocationResponse;
use App\Infrastructure\Linnworks\Support\SqlQueryBuilder;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

/**
 * @internal
 */
final class DeltaStockLevelRow extends Data
{
    public function __construct(
        #[MapInputName('sku')]
        public readonly string $sku,
        #[MapInputName('level')]
        public readonly int $level,
        #[MapInputName('lastUpdateDate')]
        public readonly string $lastUpdateDate,
    ) {}

    public function toDomain(): StockLevelDeltaDTO
    {
        return new StockLevelDeltaDTO(
            sku: Sku::fromTrusted($this->sku),
            level: $this->level,
            lastUpdateDate: CarbonImmutable::parse($this->lastUpdateDate),
        );
    }
}

/**
 * @extends AbstractLinnworksQuery<StockLevelDeltaBatchDTO>
 */
final readonly class DeltaStockLevelQuery extends AbstractLinnworksQuery
{
    public function __construct(
        private DateTimeImmutable $since,
    ) {}

    protected function buildQueryBody(): string
    {
        $locationId = StockLevelLocationResponse::DEFAULT_LOCATION_ID;
        $escapedDate = SqlQueryBuilder::escapeString($this->since->format('Y-m-d H:i:s.v'));

        return <<<SQL
            SELECT
                si.ItemNumber AS 'sku',
                CASE WHEN (sl.Quantity - sl.InOrderBook) < 0 THEN 0 ELSE (sl.Quantity - sl.InOrderBook) END AS 'level',
                CAST(sl.LastUpdateDate AS DATETIME2(0)) AS 'lastUpdateDate'
            FROM StockLevel AS sl
            INNER JOIN [StockItem] AS si ON si.pkStockItemId = sl.fkStockItemId
            WHERE sl.fkStockLocationId = '{$locationId}'
              AND CAST(sl.LastUpdateDate AS DATETIME2(0)) > {$escapedDate}
              AND si.IsArchived = 'False'
            ORDER BY sl.LastUpdateDate ASC
            SQL;
    }

    public function mapResponse(SqlQueryResponse $response): StockLevelDeltaBatchDTO
    {
        return new StockLevelDeltaBatchDTO(\array_map(
            static fn(array $row): StockLevelDeltaDTO => DeltaStockLevelRow::from($row)->toDomain(),
            $response->results,
        ));
    }
}
