<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Events;

final readonly class ContactFormProcessingFailedEvent
{
    public function __construct(
        public string $submissionId,
        public string $exceptionMessage,
        public ?bool $emailValid = null,
    ) {}
}
