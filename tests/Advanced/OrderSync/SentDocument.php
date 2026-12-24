<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\QuickBooks\OrderSync\DTOs\ExistingDocumentDTO;
use DateTimeImmutable;

final class SentDocument
{
    public function __construct(
        public readonly ExistingDocumentDTO $document,
        private DateTimeImmutable $landsAt,
    ) {}

    public function land(DateTimeImmutable $now): void
    {
        $this->landsAt = \min($this->landsAt, $now);
    }

    public function landedBy(DateTimeImmutable $now): bool
    {
        return $this->landsAt <= $now;
    }
}
