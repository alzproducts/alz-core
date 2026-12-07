<?php

declare(strict_types=1);

namespace App\Infrastructure\ReviewsIo\Responses;

use App\Domain\Catalog\Product\ValueObjects\ProductRating;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use InvalidArgumentException;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class RatingResponse extends Data implements DomainConvertibleInterface
{
    public function __construct(
        #[Required]
        public readonly string $sku,
        #[Required]
        public readonly float $averageRating,
        #[Required]
        public readonly int $numRatings,
    ) {}

    /**
     * @throws InvalidArgumentException
     */
    public function toDomain(): ProductRating
    {
        return new ProductRating(
            sku: $this->sku,
            averageRating: $this->averageRating,
            numRatings: $this->numRatings,
        );
    }
}
