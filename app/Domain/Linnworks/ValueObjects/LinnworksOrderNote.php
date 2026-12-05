<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\ValueObjects;

use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

final readonly class LinnworksOrderNote
{
    public function __construct(
        public Guid $orderNoteId,
        public DateTimeImmutable $noteDate,
        public bool $internal,
        public string $note,
        public string $createdBy,
        public ?int $noteTypeId,
    ) {}

}
