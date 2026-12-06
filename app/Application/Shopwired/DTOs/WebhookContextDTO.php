<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

use App\Application\Shopwired\Enums\WebhookTopic;
use DateTimeImmutable;

final readonly class WebhookContextDTO
{
    public function __construct(
        public DateTimeImmutable $eventTime,
        public int $webhookId,
        public WebhookTopic $topic,
    ) {}
}
