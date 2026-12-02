<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Queries;

use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use InvalidArgumentException;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use TypeError;

/**
 * Row structure for OrderRelationsQuery results.
 *
 * @internal Implementation detail of OrderRelationsQuery
 */
final class OrderRelationsRow extends Data
{
    public function __construct(
        #[MapInputName('pkRowId')]
        public readonly string $relationId,
        #[MapInputName('ParentOrderId')]
        public readonly string $parentOrderId,
        #[MapInputName('ChildOrderId')]
        public readonly string $childOrderId,
        #[MapInputName('LinkType')]
        public readonly string $linkType,
    ) {}
}

/**
 * Query every Linnworks order relation (merge, split, resend, exchange) via the Dashboards SQL API.
 *
 * `[order_relation]` has no date column and is small, so it is read whole on every run.
 *
 * @extends AbstractLinnworksQuery<list<LinnworksOrderRelationDTO>>
 *
 * @template-pattern Query Object
 */
final readonly class OrderRelationsQuery extends AbstractLinnworksQuery
{
    protected function buildQueryBody(): string
    {
        return 'SELECT pkRowId, ParentOrderId, ChildOrderId, LinkType FROM [order_relation]';
    }

    /**
     * Map query results to order relations, failing the whole response on any malformed row.
     *
     * @return list<LinnworksOrderRelationDTO>
     *
     * @throws InvalidApiResponseException When a row has a null or non-uuid id or a null link type
     */
    public function mapResponse(SqlQueryResponse $response): array
    {
        return \array_map(self::mapRow(...), $response->results);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws InvalidApiResponseException
     */
    private static function mapRow(array $row): LinnworksOrderRelationDTO
    {
        try {
            $parsed = OrderRelationsRow::from($row);

            return new LinnworksOrderRelationDTO(
                relationId: new Guid($parsed->relationId),
                parentOrderId: new Guid($parsed->parentOrderId),
                childOrderId: new Guid($parsed->childOrderId),
                linkType: $parsed->linkType,
            );
        } catch (CannotCreateData|InvalidArgumentException|TypeError $e) {
            throw new InvalidApiResponseException('Linnworks', 'Order relation row malformed', $e);
        }
    }
}
