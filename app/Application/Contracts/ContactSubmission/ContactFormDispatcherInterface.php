<?php

declare(strict_types=1);

namespace App\Application\Contracts\ContactSubmission;

interface ContactFormDispatcherInterface
{
    public function dispatchContactSubmissionProcessing(string $submissionId, string $actionId): void;
}
