<?php

declare(strict_types=1);

namespace App\Application\ReviewsIo\Results;

final readonly class RatingsUpdateResult
{
    /**
     * @param int<0, max> $processed
     * @param int<0, max> $updated
     * @param int<0, max> $skipped
     * @param int<0, max> $failed
     * @param list<int> $failedProductIds
     */
    public function __construct(
        public int $processed,
        public int $updated,
        public int $skipped,
        public int $failed,
        public array $failedProductIds = [],
    ) {}

    public function hasFailures(): bool
    {
        return $this->failed > 0;
    }
}
