<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

use App\Application\Contracts\Inventory\ProductStockRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\Sku;

final class InMemoryStockRepository implements ProductStockRepositoryInterface
{
    /** @var array<string, Sku> */
    private array $unconfirmed = [];

    /** @var array<string, int> */
    private array $attempts = [];

    /** @var array<string, int> */
    private array $refusals = [];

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
            $this->attempts[$item->sku->value] = ($this->attempts[$item->sku->value] ?? 0) + 1;
        }
    }

    public function recordRefusedPush(array $items): array
    {
        $dropped = [];
        foreach ($items as $item) {
            $sku = $item->sku->value;
            $this->refusals[$sku] = ($this->refusals[$sku] ?? 0) + 1;

            if ($this->refusals[$sku] >= self::MAX_REFUSED_PUSHES && $this->refusals[$sku] === ($this->attempts[$sku] ?? 0)) {
                $dropped[] = $item->sku;
                $this->clear($sku);
            }
        }

        return $dropped;
    }

    public function recordConfirmedPush(array $items): void
    {
        foreach ($items as $item) {
            $this->stock[$item->sku->value] = $item->quantity;
            $this->clear($item->sku->value);
        }
    }

    private function clear(string $sku): void
    {
        unset($this->unconfirmed[$sku], $this->attempts[$sku], $this->refusals[$sku]);
    }
}
