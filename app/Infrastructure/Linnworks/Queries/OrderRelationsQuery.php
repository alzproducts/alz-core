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
 * @internal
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
 * @extends AbstractLinnworksQuery<list<LinnworksOrderRelationDTO>>
 */
final readonly class OrderRelationsQuery extends AbstractLinnworksQuery
{
    protected function buildQueryBody(): string
    {
        return 'SELECT pkRowId, ParentOrderId, ChildOrderId, LinkType FROM [order_relation]';
    }

    /**
     * @return list<LinnworksOrderRelationDTO>
     *
     * @throws InvalidApiResponseException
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
