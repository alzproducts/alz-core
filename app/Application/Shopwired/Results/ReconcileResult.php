<?php

declare(strict_types=1);

namespace App\Application\Shopwired\Results;

final readonly class ReconcileResult
{
    /**
     * @param int<0, max> $apiCount
     * @param int<0, max> $localCount
     * @param int<0, max> $orphansFound
     * @param int<0, max> $orphansDeleted
     * @param list<int> $orphanIds
     */
    public function __construct(
        public int $apiCount,
        public int $localCount,
        public int $orphansFound = 0,
        public int $orphansDeleted = 0,
        public array $orphanIds = [],
        public bool $skipped = false,
    ) {}

    public function hasOrphans(): bool
    {
        return $this->orphansFound > 0;
    }

    public function allOrphansDeleted(): bool
    {
        return $this->orphansFound === $this->orphansDeleted;
    }

    public function wasSkipped(): bool
    {
        return $this->skipped;
    }

    /**
     * @param int<0, max> $apiCount
     * @param int<0, max> $localCount
     */
    public static function noOrphans(int $apiCount, int $localCount): self
    {
        return new self(
            apiCount: $apiCount,
            localCount: $localCount,
        );
    }

    /**
     * @param int<0, max> $localCount
     */
    public static function skipped(int $localCount): self
    {
        return new self(
            apiCount: 0,
            localCount: $localCount,
            skipped: true,
        );
    }
}
