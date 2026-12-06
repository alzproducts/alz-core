<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

enum PopularityBucket: string
{
    case MostPopular = 'most_popular';
    case LeastPopular = 'least_popular';

    public const int SKU_POPULARITY_MAX_RANK = 12;

    public const int RANKS_PER_BUCKET = 3;

    /**
     * @return array{int, int}
     */
    public function rankRange(): array
    {
        return match ($this) {
            self::MostPopular => [1, self::RANKS_PER_BUCKET],
            self::LeastPopular => [self::SKU_POPULARITY_MAX_RANK - self::RANKS_PER_BUCKET + 1, self::SKU_POPULARITY_MAX_RANK],
        };
    }
}
