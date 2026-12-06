<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Brand\ValueObjects\Brand as DomainBrand;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use DateMalformedStringException;
use DateTimeImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * @see https://shopwired.readme.io/docs/brands
 */
#[MapInputName(SnakeCaseMapper::class)]
final class BrandResponse extends Data implements DomainConvertibleInterface
{
    /**
     * @param array<string, mixed> $customFields
     */
    public function __construct(
        public readonly int $id,
        public readonly string $createdAt,
        public readonly string $title,
        public readonly ?string $description,
        public readonly string $slug,
        public readonly string $url,
        public readonly bool $active,
        public readonly bool $featured,
        public readonly int $sortOrder,
        public readonly ?string $metaTitle,
        public readonly ?string $metaKeywords,
        public readonly ?string $metaDescription,
        public readonly ?BrandImageResponse $image = null,
        public readonly array $customFields = [],
    ) {}

    /**
     * @throws InvalidApiResponseException
     */
    public function toDomain(): DomainBrand
    {
        try {
            $createdAt = new DateTimeImmutable($this->createdAt);
        } catch (DateMalformedStringException $e) {
            throw new InvalidApiResponseException(
                serviceName: 'Shopwired',
                message: "Invalid date format in brand {$this->id}",
                previous: $e,
            );
        }

        return new DomainBrand(
            id: $this->id,
            createdAt: $createdAt,
            title: $this->title,
            description: $this->description,
            slug: $this->slug,
            url: $this->url,
            active: $this->active,
            featured: $this->featured,
            sortOrder: $this->sortOrder,
            metaTitle: $this->metaTitle,
            metaKeywords: $this->metaKeywords,
            metaDescription: $this->metaDescription,
            image: $this->image?->url !== null ? $this->image->toDomain() : null,
            customFields: $this->customFields,
        );
    }
}
