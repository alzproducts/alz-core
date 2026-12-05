<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;

final readonly class LinnworksOrderRelationDTO
{
    public function __construct(
        public Guid $relationId,
        public Guid $parentOrderId,
        public Guid $childOrderId,
        public string $linkType,
    ) {}
}
