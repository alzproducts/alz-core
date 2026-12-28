<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Shopwired\Enums\WebhookTopic;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

interface WebhookIdempotencyServiceInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function isSuperseded(IntId $subjectId, WebhookTopic $topic, int $webhookId): bool;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function recordProcessed(IntId $subjectId, WebhookTopic $topic, int $webhookId, DateTimeImmutable $eventTime): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function cleanup(DateTimeImmutable $before): int;
}
