<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Domain\ValueObjects\IntId;

final readonly class ProductRatingChangeCommand
{
    public function __construct(
        public IntId $productId,
        public ?string $newAverageRating,
        public int $newNumRatings,
    ) {}
}
