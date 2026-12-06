<?php

declare(strict_types=1);

namespace App\Application\Notifications\DTOs;

use DateTimeImmutable;

final readonly class AlertNotificationDataDTO
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        public string $title,
        public string $message,
        public array $context,
        public DateTimeImmutable $firedAt,
    ) {}
}
