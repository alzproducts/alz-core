<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Events;

use DateTimeImmutable;

final readonly class AdminAlertEvent
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        public string $title,
        public string $message,
        public DateTimeImmutable $firedAt,
        public array $context = [],
    ) {}
}
