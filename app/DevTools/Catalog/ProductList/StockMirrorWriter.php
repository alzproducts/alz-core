<?php

declare(strict_types=1);

namespace App\DevTools\Catalog\ProductList;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;
use App\Infrastructure\Shopwired\Repositories\EloquentProductStockRepository;
use RuntimeException;

final class StockMirrorWriter
{
    /** @var list<ItemStockLevel> */
    private array $originalLevels = [];

    private bool $bumped = false;

    public function __construct(
        private readonly EloquentProductStockRepository $stock,
    ) {}

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function captureBaseline(): void
    {
        $this->originalLevels = $this->stock->getAllStockLevelsFlooredAtZero();
        $this->bumped = false;
    }

    public function skuCount(): int
    {
        return \count($this->originalLevels);
    }

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function mirror(): void
    {
        $this->bumped = ! $this->bumped;

        $this->stock->updateStockLevels($this->bumped ? $this->bumpedLevels() : $this->originalLevels);
    }

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function restore(): void
    {
        $this->stock->updateStockLevels($this->originalLevels);
        $this->bumped = false;
    }

    /**
     * @return list<ItemStockLevel>
     */
    private function bumpedLevels(): array
    {
        return \array_map(
            static fn(ItemStockLevel $level): ItemStockLevel => new ItemStockLevel($level->sku, $level->quantity + 1),
            $this->originalLevels,
        );
    }
}
