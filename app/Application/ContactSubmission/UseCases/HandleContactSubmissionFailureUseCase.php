<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\UseCases;

use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\EmailValidationServiceInterface;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\Events\ContactFormProcessingFailedEvent;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class HandleContactSubmissionFailureUseCase
{
    public function __construct(
        private ContactSubmissionActionRepositoryInterface $actionRepository,
        private ContactSubmissionRepositoryInterface $submissionRepository,
        private EmailValidationServiceInterface $emailValidator,
        private LoggerInterface $logger,
        private Dispatcher $eventDispatcher,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(string $submissionId, string $actionId, string $claimToken, string $errorMessage): ClaimedWrite
    {
        $this->logger->info('Handling contact submission failure', $this->logContext($submissionId, $actionId));

        $this->logger->error('Contact submission processing permanently failed', [
            ...$this->logContext($submissionId, $actionId),
            'exception' => $errorMessage,
        ]);

        if ($this->actionRepository->failClaim($actionId, $claimToken, $errorMessage) === ClaimedWrite::ClaimLost) {
            $this->logger->warning('Contact submission action claim lost', $this->logContext($submissionId, $actionId));

            return ClaimedWrite::ClaimLost;
        }

        $this->notifyFailed($submissionId, $errorMessage);

        return ClaimedWrite::Written;
    }

    /**
     * @return array{submission_id: string, action_id: string}
     */
    private function logContext(string $submissionId, string $actionId): array
    {
        return [
            'submission_id' => $submissionId,
            'action_id' => $actionId,
        ];
    }

    private function notifyFailed(string $submissionId, string $errorMessage): void
    {
        $this->eventDispatcher->dispatch(new ContactFormProcessingFailedEvent(
            submissionId: $submissionId,
            exceptionMessage: $errorMessage,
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
