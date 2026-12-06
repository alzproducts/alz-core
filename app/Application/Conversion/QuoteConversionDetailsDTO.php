<?php

declare(strict_types=1);

namespace App\Application\Conversion;

final readonly class QuoteConversionDetailsDTO
{
    public function __construct(
        public float $value,
        public string $convertedAt,
    ) {}
}
