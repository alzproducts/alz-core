<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Events;

use App\Domain\ValueObjects\Uuid;

final readonly class ImageUploadedToShopwiredEvent
{
    public function __construct(
        public Uuid $imageId,
    ) {}
}
