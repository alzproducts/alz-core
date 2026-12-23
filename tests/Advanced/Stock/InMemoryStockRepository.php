<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\Sku;

final class InMemoryStockRepository implements ProductStockRepositoryInterface
{
    /** @var array<string, Sku> */
    private array $unconfirmed = [];

    /**
     * @param array<string, int> $stock
     */
    public function __construct(
        private array $stock,
    ) {}

    /**
     * @return array<string, int>
     */
    public function stock(): array
    {
        return $this->stock;
    }

    public function getAllStockLevelsFlooredAtZero(): array
    {
        return ItemLevels::of($this->stock);
    }

    public function getStockLevelsFlooredAtZeroBySkus(array $skus): array
    {
        return ItemLevels::of(\array_intersect_key(
            $this->stock,
            \array_flip(\array_map(static fn(Sku $sku): string => $sku->value, $skus)),
        ));
    }

    public function getUnconfirmedPushSkus(): array
    {
        return \array_values($this->unconfirmed);
    }

    public function markPushUnconfirmed(array $items): void
    {
        foreach ($items as $item) {
            $this->unconfirmed[$item->sku->value] = $item->sku;
        }
    }

    public function recordConfirmedPush(array $items): void
    {
        foreach ($items as $item) {
            $this->stock[$item->sku->value] = $item->quantity;
            unset($this->unconfirmed[$item->sku->value]);
        }
    }
}
