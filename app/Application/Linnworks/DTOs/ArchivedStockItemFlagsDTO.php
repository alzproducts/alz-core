<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use App\Domain\ValueObjects\Guid;

final readonly class ArchivedStockItemFlagsDTO
{
    /**
     * @param list<Guid> $archivedIds
     * @param list<Guid> $deletedIds
     */
    public function __construct(
        public array $archivedIds,
        public array $deletedIds,
    ) {}
}
