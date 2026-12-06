<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use Spatie\LaravelData\Data;

/**
 * @see https://shopwired.readme.io/reference/webhooks
 */
final class WebhookEventResponse extends Data
{
    public function __construct(
        public readonly string $timestamp,
        public readonly WebhookEventPayloadResponse $event,
    ) {}
}
