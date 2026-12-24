<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

use App\Application\Contracts\Linnworks\StockDashboardsClientInterface;
use App\Application\Inventory\DTOs\StockLevelDeltaBatchDTO;
use App\Application\Inventory\DTOs\StockLevelDeltaDTO;
use App\Application\Linnworks\DTOs\ArchivedStockItemFlagsDTO;
use App\Application\Linnworks\DTOs\ModifiedStockItemsPageDTO;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use DateTimeImmutable;
use LogicException;

final class InMemoryLinnworks implements StockDashboardsClientInterface
{
    /** @var array<string, StockLevelDeltaDTO> the last change of each SKU */
    private array $changes = [];

    public function __construct(
        private DateTimeImmutable $clock,
    ) {}

    public function setStock(string $sku, int $quantity): void
    {
        // intentional: Linnworks times are whole seconds, and a change in the same second as the cursor would be missed.
        $this->clock = $this->clock->modify('+1 second');
        $this->changes[$sku] = new StockLevelDeltaDTO(Sku::fromTrusted($sku), $quantity, $this->clock);
    }

    /**
     * @return array<string, int>
     */
    public function stock(): array
    {
        return \array_map(static fn(StockLevelDeltaDTO $change): int => $change->level, $this->changes);
    }

    public function getAllStockLevels(): array
    {
        return ItemLevels::of($this->stock());
    }

    public function getStockLevelsSince(DateTimeImmutable $since): StockLevelDeltaBatchDTO
    {
        return new StockLevelDeltaBatchDTO(\array_values(\array_filter(
            $this->changes,
            static fn(StockLevelDeltaDTO $change): bool => $change->lastUpdateDate > $since,
        )));
    }

    public function getModifiedStockItemIdsSince(DateTimeImmutable $since): ModifiedStockItemsPageDTO
    {
        throw self::unused();
    }

    public function getArchivedStockItemIds(): ArchivedStockItemFlagsDTO
    {
        throw self::unused();
    }

    public function getArchivedStockItemsFull(): array
    {
        throw self::unused();
    }

    public function getCompositeStockItemIds(): array
    {
        throw self::unused();
    }

    public function getCompositeDefinitions(): array
    {
        throw self::unused();
    }

    public function getChannelSkuLinks(): array
    {
        throw self::unused();
    }

    private static function unused(): LogicException
    {
        return new LogicException('A stock sync only reads stock levels');
    }
}
