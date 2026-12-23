<?php

declare(strict_types=1);

namespace App\Application\Inventory\DTOs;

use App\Application\Inventory\Enums\SkuChangeStatus;

final readonly class OverdueSkuChangeDTO
{
    public function __construct(
        public string $changeId,
        public string $oldSku,
        public string $newSku,
        public SkuChangeStatus $status,
    ) {}
}
