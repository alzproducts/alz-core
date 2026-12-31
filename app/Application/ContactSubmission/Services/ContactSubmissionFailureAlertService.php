<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\Services;

use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\EmailValidationServiceInterface;
use App\Domain\ContactSubmission\Events\ContactFormProcessingFailedEvent;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ContactSubmissionFailureAlertService
{
    public function __construct(
        private ContactSubmissionRepositoryInterface $submissionRepository,
        private EmailValidationServiceInterface $emailValidator,
        private LoggerInterface $logger,
        private Dispatcher $eventDispatcher,
    ) {}

    public function send(string $submissionId, string $cause): void
    {
        $this->eventDispatcher->dispatch(new ContactFormProcessingFailedEvent(
            submissionId: $submissionId,
            exceptionMessage: $cause,
            emailValid: $this->validateEmail($submissionId),
        ));
    }

    private function validateEmail(string $submissionId): ?bool
    {
        $emailValid = null;

        try {
            $submission = $this->submissionRepository->findById($submissionId);
            $emailValid = $this->emailValidator->looksDeliverable($submission->form->email);
        } catch (Throwable $e) {
            $this->logger->warning('Could not validate email for failure notification', [
                'submission_id' => $submissionId,
                'exception' => $e::class,
            ]);
        }

        return $emailValid;
    }
}
