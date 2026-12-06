<?php

declare(strict_types=1);

namespace App\Application\Inventory\Results;

final readonly class GenerateVariantSkusResult
{
    /**
     * @param list<string> $createdVariants
     * @param list<int> $failedVariationIds
     */
    public function __construct(
        public int $total,
        public int $skipped,
        public int $created,
        public int $failed,
        public string $productTitle = '',
        public array $createdVariants = [],
        public array $failedVariationIds = [],
    ) {}

    public function hasFailures(): bool
    {
        return $this->failed > 0;
    }

    public function allSucceeded(): bool
    {
        return $this->failed === 0;
    }

    public static function noVariations(string $productTitle = ''): self
    {
        return new self(
            total: 0,
            skipped: 0,
            created: 0,
            failed: 0,
            productTitle: $productTitle,
        );
    }

    public static function allSkipped(int $total, string $productTitle = ''): self
    {
        return new self(
            total: $total,
            skipped: $total,
            created: 0,
            failed: 0,
            productTitle: $productTitle,
        );
    }
}
