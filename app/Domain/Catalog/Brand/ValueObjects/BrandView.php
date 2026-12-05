<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Brand\ValueObjects;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

final readonly class BrandView
{
    public function __construct(
        public IntId $id,
        public string $title,
        public string $slug,
        public BrandLinks $links,
        public bool $active,
        public bool $featured,
        public int $sortOrder,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public ?BrandImage $image,
        public DateTimeImmutable $createdAt,
        public ?string $description = null,
        public ?string $description2 = null,
        public ?CustomFieldValueList $customFields = null,
    ) {}
}
