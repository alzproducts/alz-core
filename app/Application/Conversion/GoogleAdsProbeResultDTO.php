<?php

declare(strict_types=1);

namespace App\Application\Conversion;

final readonly class GoogleAdsProbeResultDTO
{
    private function __construct(
        public ?string $rejectionDetail,
    ) {}

    public static function accepted(): self
    {
        return new self(null);
    }

    public static function rejected(string $detail): self
    {
        return new self($detail);
    }
}
