<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

enum PopularityBucket: string
{
    case MostPopular = 'most_popular';
    case LeastPopular = 'least_popular';

    /**
     * @return array{int, int}
     */
    public function rankRange(): array
    {
        return match ($this) {
            self::MostPopular => [1, 3],
            self::LeastPopular => [10, 12],
        };
    }
}
