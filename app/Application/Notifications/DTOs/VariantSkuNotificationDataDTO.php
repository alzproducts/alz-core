<?php

declare(strict_types=1);

namespace App\Application\Notifications\DTOs;

final readonly class VariantSkuNotificationDataDTO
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
