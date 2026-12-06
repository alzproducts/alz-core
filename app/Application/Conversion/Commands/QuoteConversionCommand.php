<?php

declare(strict_types=1);

namespace App\Application\Conversion\Commands;

use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;

final readonly class QuoteConversionCommand
{
    public function __construct(
        public Uuid $submissionId,
        public Uuid $actionId,
        public Money $value,
        public DateTimeImmutable $convertedAt,
        public AdPlatform $platform,
    ) {}
}
