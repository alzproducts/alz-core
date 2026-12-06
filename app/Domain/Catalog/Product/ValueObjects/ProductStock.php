<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

final readonly class ProductStock
{
    public function __construct(
        public ?int $quantity,
        public ?int $available,
        public ?int $inOrder,
        public ?int $due,
        public bool $jit,
        public int $aggregateAvailable,
        public int $aggregatePhysical,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'quantity' => $this->quantity,
            'available' => $this->available,
            'in_order' => $this->inOrder,
            'due' => $this->due,
            'jit' => $this->jit,
            'aggregate_available' => $this->aggregateAvailable,
            'aggregate_physical' => $this->aggregatePhysical,
        ];
    }
}
