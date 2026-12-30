<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

final readonly class ProductImageMasterDTO
{
    public function __construct(
        public int $version,
        public string $storageKey,
    ) {}
}
