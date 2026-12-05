<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Category\ValueObjects;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

final readonly class CategoryView
{
    /**
     * @param ?list<IntId> $parentIds
     */
    public function __construct(
        public IntId $id,
        public string $title,
        public string $slug,
        public CategoryLinks $links,
        public bool $active,
        public bool $featured,
        public int $sortOrder,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public ?CategoryImage $image,
        public DateTimeImmutable $createdAt,
        public bool $isMainCategory = false,
        public ?string $description = null,
        public ?string $description2 = null,
        public ?array $parentIds = null,
        public ?CustomFieldValueList $customFields = null,
    ) {}
}
