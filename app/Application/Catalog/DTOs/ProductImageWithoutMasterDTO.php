<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;

final readonly class ProductImageWithoutMasterDTO
{
    /**
     * @param DateTimeImmutable|null $importFailedAt When its last import failed, null when none has
     */
    public function __construct(
        public Uuid $imageId,
        public ?DateTimeImmutable $importFailedAt,
    ) {}
}
