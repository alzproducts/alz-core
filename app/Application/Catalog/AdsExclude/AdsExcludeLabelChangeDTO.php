<?php

declare(strict_types=1);

namespace App\Application\Catalog\AdsExclude;

use App\Domain\ValueObjects\IntId;

final readonly class AdsExcludeLabelChangeDTO
{
    public function __construct(
        public IntId $productId,
        public bool $exclude,
    ) {}
}
