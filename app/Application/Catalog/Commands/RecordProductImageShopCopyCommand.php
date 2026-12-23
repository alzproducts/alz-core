<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Domain\ValueObjects\Uuid;

final readonly class RecordProductImageShopCopyCommand
{
    public function __construct(
        public Uuid $imageId,
        public string $storageKey,
        public int $width,
        public int $height,
        public int $fileSize,
        public int $settingsVersion,
        public int $masterVersion,
    ) {}
}
