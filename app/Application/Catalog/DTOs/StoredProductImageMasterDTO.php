<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Domain\ValueObjects\Uuid;

final readonly class StoredProductImageMasterDTO
{
    public function __construct(
        public Uuid $masterId,
        public string $storageKey,
    ) {}
}
