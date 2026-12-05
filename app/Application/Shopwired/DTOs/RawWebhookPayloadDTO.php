<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

use DateTimeImmutable;

final readonly class RawWebhookPayloadDTO
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public DateTimeImmutable $eventTime,
        public int $webhookId,
        public string $topic,
        public int $subjectId,
        public array $data,
    ) {}
}
