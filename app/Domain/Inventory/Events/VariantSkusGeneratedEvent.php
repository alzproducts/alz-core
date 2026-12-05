<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Events;

final readonly class VariantSkusGeneratedEvent
{
    /**
     * @param list<string> $createdVariants
     */
    public function __construct(
        public int $productId,
        public string $productTitle,
        public int $created,
        public int $skipped,
        public int $failed,
        public array $createdVariants,
    ) {}
}
