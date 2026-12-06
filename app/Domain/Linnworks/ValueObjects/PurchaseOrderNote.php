<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\ValueObjects;

use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

final readonly class PurchaseOrderNote
{
    public function __construct(
        public Guid $pkPurchaseOrderNoteId,
        public string $note,
        public ?DateTimeImmutable $dateTime,
        public ?string $userName,
    ) {}
}
