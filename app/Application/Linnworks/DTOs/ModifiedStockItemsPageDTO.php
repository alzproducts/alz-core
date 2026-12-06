<?php

declare(strict_types=1);

namespace App\Application\Linnworks\DTOs;

use DateTimeImmutable;

final readonly class ModifiedStockItemsPageDTO
{
    /**
     * @param list<ModifiedStockItemDTO> $items
     */
    public function __construct(
        public array $items,
        public bool $truncated,
    ) {}

    public function latestModifiedDate(): ?DateTimeImmutable
    {
        $latest = null;

        foreach ($this->items as $item) {
            if ($latest === null || $item->modifiedDate > $latest) {
                $latest = $item->modifiedDate;
            }
        }

        return $latest;
    }
}
