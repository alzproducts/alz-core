<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Category\ValueObjects;

final readonly class CategoryImage
{
    public function __construct(
        public string $url,
    ) {}
}
