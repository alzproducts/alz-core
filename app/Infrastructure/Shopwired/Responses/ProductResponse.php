<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use DateTimeImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Casts\DateTimeInterfaceCast;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * @see https://shopwired.readme.io/reference/getproduct
 */
#[MapInputName(SnakeCaseMapper::class)]
final class ProductResponse extends Data
{
    public const string GTIN_NOT_APPLICABLE = 'Does not apply';

    /**
     * @param list<ProductVariationResponse> $variations
     * @param list<ProductImageResponse> $images
     * @param list<array{id: int, title: string, ...}> $categories
     * @param array<string, mixed> $customFields
     * @param array<int|string, list<string>> $filters
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $sku,
        public readonly ?string $gtin,
        public readonly string $title,
        public readonly ?string $description,
        public readonly string $slug,
        public readonly string $url,
        public readonly float $price,
        public readonly ?float $costPrice,
        public readonly ?float $salePrice,
        public readonly ?float $comparePrice,
        public readonly int $stock,
        public readonly ?int $sortOrder,
        #[MapInputName('active')]
        public readonly bool $isActive,
        public readonly bool $vatExclusive,
        public readonly bool $vatRelief,
        public readonly ?float $weight,
        public readonly ?string $metaTitle,
        public readonly ?string $metaDescription,
        #[WithCast(DateTimeInterfaceCast::class, format: [\DATE_RFC2822, \DATE_ATOM])]
        public readonly DateTimeImmutable $createdAt,
        #[WithCast(DateTimeInterfaceCast::class, format: [\DATE_RFC2822, \DATE_ATOM])]
        public readonly DateTimeImmutable $updatedAt,
        #[DataCollectionOf(ProductVariationResponse::class)]
        public readonly array $variations,
        #[DataCollectionOf(ProductImageResponse::class)]
        public readonly array $images,
        public readonly array $categories,
        public readonly array $filters,
        public readonly array $customFields = [],
    ) {}

    /**
     * @return list<int>
     */
    public function getCategoryIds(): array
    {
        return \array_map(
            static fn(array $category): int => $category['id'],
            $this->categories,
        );
    }
}
