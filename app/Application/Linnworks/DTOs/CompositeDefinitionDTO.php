<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;

final readonly class CompositeDefinitionDTO
{
    public function __construct(
        public Guid $packStockItemId,
        public Guid $componentStockItemId,
        public float $quantity,
    ) {}
}
