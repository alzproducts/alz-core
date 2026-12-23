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
    /** @var array<string, int> */
    public array $stock = [];

    /** @var array<string, DateTimeImmutable> */
    private array $changedAt = [];

    public function __construct(
        private DateTimeImmutable $clock,
    ) {}

    public function setStock(string $sku, int $quantity): void
    {
        // intentional: Linnworks times are whole seconds, and a change in the same second as the cursor would be missed.
        $this->clock = $this->clock->modify('+1 second');
        $this->stock[$sku] = $quantity;
        $this->changedAt[$sku] = $this->clock;
    }

    public function getAllStockLevels(): array
    {
        return ItemLevels::of($this->stock);
    }

    public function getStockLevelsSince(DateTimeImmutable $since): StockLevelDeltaBatchDTO
    {
        $rows = [];
        foreach (\array_filter($this->changedAt, static fn(DateTimeImmutable $changed): bool => $changed > $since) as $sku => $changed) {
            $rows[] = new StockLevelDeltaDTO(Sku::fromTrusted($sku), $this->stock[$sku], $changed);
        }

        return new StockLevelDeltaBatchDTO($rows);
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

    private static function unused(): LogicException
    {
        return new LogicException('A stock sync only reads stock levels');
    }
}
