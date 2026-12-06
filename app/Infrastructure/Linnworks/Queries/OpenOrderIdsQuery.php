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
final class OpenOrderIdsRow extends Data
{
    public function __construct(
        #[MapInputName('pkOrderID')]
        public readonly string $orderId,
    ) {}
}

/**
 * @extends AbstractLinnworksQuery<list<Guid>>
 */
final readonly class OpenOrderIdsQuery extends AbstractLinnworksQuery
{
    protected function buildQueryBody(): string
    {
        return 'SELECT pkOrderID FROM [Open_Order]';
    }

    /**
     * @return list<Guid>
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        return \array_map(
            static fn(array $row): Guid => new Guid(OpenOrderIdsRow::from($row)->orderId),
            $response->results,
        );
    }
}
