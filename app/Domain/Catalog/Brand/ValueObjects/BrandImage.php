<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Brand\ValueObjects;

final readonly class BrandImage
{
    public function __construct(
        public string $url,
    ) {}
}
