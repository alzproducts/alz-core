<?php

declare(strict_types=1);

namespace App\Application\Feeds;

final readonly class ProductSearchFeedProcessingResult
{
    public function __construct(
        public int $itemsProcessed,
        public int $titlesSubstituted,
        public float $durationSeconds,
    ) {}
}
