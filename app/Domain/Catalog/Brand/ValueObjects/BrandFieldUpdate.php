<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Brand\ValueObjects;

use App\Domain\Catalog\Brand\Enums\BrandUpdatableField;

final readonly class BrandFieldUpdate
{
    private function __construct(
        public BrandUpdatableField $field,
        public string $value,
    ) {}

    public static function title(string $title): self
    {
        return new self(BrandUpdatableField::Title, $title);
    }

    public static function description(string $description): self
    {
        return new self(BrandUpdatableField::Description, $description);
    }

    public static function metaTitle(string $metaTitle): self
    {
        return new self(BrandUpdatableField::MetaTitle, $metaTitle);
    }

    public static function metaDescription(string $metaDescription): self
    {
        return new self(BrandUpdatableField::MetaDescription, $metaDescription);
    }
}
