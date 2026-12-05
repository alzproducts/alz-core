<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

final readonly class ModifiedStockItemDTO
{
    public function __construct(
        public Guid $stockItemId,
        public DateTimeImmutable $modifiedDate,
    ) {}
}
