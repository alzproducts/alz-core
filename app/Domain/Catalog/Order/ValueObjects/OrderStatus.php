<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

final readonly class OrderStatus
{
    public function __construct(
        public int $id,
        public OrderStatusType $name,
        public string $type,
        public int $sortOrder,
    ) {}
}
