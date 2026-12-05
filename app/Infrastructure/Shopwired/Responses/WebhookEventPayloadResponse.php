<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Infrastructure\Shopwired\Enums\WebhookSubjectType;
use App\Infrastructure\Shopwired\Enums\WebhookTopic;
use Spatie\LaravelData\Data;

/**
 * @see https://shopwired.readme.io/reference/webhooks
 */
final class WebhookEventPayloadResponse extends Data
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly int $id,
        public readonly string $createdAt,
        public readonly WebhookTopic $topic,
        public readonly WebhookSubjectType $subjectType,
        public readonly int $subjectId,
        public readonly array $data,
    ) {}
}
