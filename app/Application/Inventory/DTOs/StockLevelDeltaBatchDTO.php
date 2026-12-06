<?php

declare(strict_types=1);

namespace App\Application\Inventory\DTOs;

use DateTimeImmutable;

final readonly class StockLevelDeltaBatchDTO
{
    /**
     * @param list<StockLevelDeltaDTO> $rows
     */
    public function __construct(
        public array $rows,
    ) {}

    /**
     * @return list<StockLevelDeltaDTO>
     */
    public function latestPerSku(): array
    {
        $bySku = [];

        foreach ($this->rows as $row) {
            $current = $bySku[$row->sku->value] ?? null;
            if ($current === null || $row->lastUpdateDate >= $current->lastUpdateDate) {
                $bySku[$row->sku->value] = $row;
            }
        }

        return \array_values($bySku);
    }

    public function latestUpdateDate(): ?DateTimeImmutable
    {
        $latest = null;

        foreach ($this->rows as $row) {
            if ($latest === null || $row->lastUpdateDate > $latest) {
                $latest = $row->lastUpdateDate;
            }
        }

        return $latest;
    }
}
