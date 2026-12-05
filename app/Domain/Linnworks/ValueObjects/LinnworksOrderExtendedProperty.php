<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\ValueObjects;

use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

final readonly class LinnworksOrderExtendedProperty
{
    public function __construct(
        public Guid $rowId,
        public string $name,
        public string $value,
        public string $type,
        public ?DateTimeImmutable $createDate,
        public ?DateTimeImmutable $lastUpdate,
        public string $updatedBy,
    ) {}
}
