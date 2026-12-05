<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Category\ValueObjects\Category as DomainCategory;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use DateMalformedStringException;
use DateTimeImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Optional;

#[MapInputName(SnakeCaseMapper::class)]
final class CategoryWebhookResponse extends Data
{
    /**
     * @param list<CategoryResponse> $parents
     * @param array<string, mixed> $customFields
     */
    public function __construct(
        public readonly int $id,
        public readonly string $createdAt,
        public readonly string $title,
        public readonly ?string $description,
        public readonly ?string $description2,
        public readonly string $slug,
        public readonly string $url,
        public readonly bool $active,
        public readonly bool $featured,
        public readonly bool $tradeOnly,
        public readonly int $sortOrder,
        public readonly ?string $metaTitle,
        public readonly ?string $metaDescription,
        public readonly ?string $metaKeywords,
        public readonly bool $metaNoIndex,
        public readonly ?CategoryImageResponse $image = null,
        #[DataCollectionOf(CategoryResponse::class)]
        public readonly array|Optional $parents = new Optional(),
        public readonly array|Optional $customFields = new Optional(),
    ) {}

    /**
     * @return list<string>
     */
    public function presentEmbeds(): array
    {
        $embeds = [];

        if (! $this->parents instanceof Optional) {
            $embeds[] = 'parents';
        }

        if (! $this->customFields instanceof Optional) {
            $embeds[] = 'custom_fields';
        }

        return $embeds;
    }

    /**
     * @throws InvalidApiResponseException
     */
    public function toDomain(): DomainCategory
    {
        try {
            $createdAt = new DateTimeImmutable($this->createdAt);
        } catch (DateMalformedStringException $e) {
            throw new InvalidApiResponseException(
                serviceName: 'Shopwired',
                message: "Invalid date format in category {$this->id}",
                previous: $e,
            );
        }

        $parentIds = $this->parents instanceof Optional
            ? []
            : \array_map(static fn(CategoryResponse $parent): int => $parent->id, $this->parents);

        return new DomainCategory(
            id: $this->id,
            createdAt: $createdAt,
            title: $this->title,
            description: $this->description,
            description2: $this->description2,
            slug: $this->slug,
            url: $this->url,
            active: $this->active,
            featured: $this->featured,
            tradeOnly: $this->tradeOnly,
            sortOrder: $this->sortOrder,
            metaTitle: $this->metaTitle,
            metaDescription: $this->metaDescription,
            metaKeywords: $this->metaKeywords,
            metaNoIndex: $this->metaNoIndex,
            image: $this->image?->url !== null ? $this->image->toDomain() : null,
            ancestorIdsNearestFirst: $parentIds,
            customFields: $this->customFields instanceof Optional ? [] : $this->customFields,
        );
    }
}
