<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

use DateTimeImmutable;

final readonly class CatchUpCandidateWindowDTO
{
    public function __construct(
        public string $realmId,
        public DateTimeImmutable $from,
        public DateTimeImmutable $before,
    ) {}
}
