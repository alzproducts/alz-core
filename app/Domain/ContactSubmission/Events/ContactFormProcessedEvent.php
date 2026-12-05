<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Events;

use App\Domain\ValueObjects\IntId;

final readonly class ContactFormProcessedEvent
{
    public function __construct(
        public string $submissionId,
        public IntId $conversationId,
        public string $customerName,
        public string $customerEmail,
    ) {}
}
