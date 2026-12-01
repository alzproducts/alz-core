<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

use DateTimeImmutable;

/**
 * The placement window a catch-up run may queue orders from: `$from` up to but not including `$before`.
 */
final readonly class CatchUpCandidateWindowDTO
{
    public function __construct(
        public string $realmId,
        public DateTimeImmutable $from,
        public DateTimeImmutable $before,
    ) {}
}
