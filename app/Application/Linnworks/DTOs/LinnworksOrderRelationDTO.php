<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;

/**
 * One Linnworks order relation: a merge, split, resend or exchange link between two orders.
 *
 * `linkType` is Linnworks' `LinkType` value as given; the catalog views that read relations own its meaning.
 */
final readonly class LinnworksOrderRelationDTO
{
    public function __construct(
        public Guid $relationId,
        public Guid $parentOrderId,
        public Guid $childOrderId,
        public string $linkType,
    ) {}
}
