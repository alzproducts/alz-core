<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shopwired\Webhooks\DTOs;

use Spatie\LaravelData\Data;

final class WebhookEventPayloadDTO extends Data
{
    /**
     * @param array<string, mixed> $data Event payload — structure varies by topic
     */
    public function __construct(
        public readonly int $id,
        public readonly string $topic,
        public readonly int $subjectId,
        public readonly array $data,
    ) {}
}
