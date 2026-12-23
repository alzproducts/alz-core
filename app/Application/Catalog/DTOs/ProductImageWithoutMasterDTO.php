<?php

declare(strict_types=1);

namespace App\Application\Catalog\DTOs;

use App\Domain\ValueObjects\Uuid;

final readonly class ProductImageWithoutMasterDTO
{
    /**
     * @param string|null $failureReason Why its last import failed, null when none has
     */
    public function __construct(
        public Uuid $imageId,
        public ?string $failureReason,
    ) {}
}
