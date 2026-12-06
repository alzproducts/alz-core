<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\Results;

final readonly class SubmitContactFormResult
{
    public function __construct(
        public string $submissionId,
        public string $actionId,
    ) {}
}
