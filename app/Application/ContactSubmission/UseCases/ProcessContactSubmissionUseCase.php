<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\UseCases;

use App\Application\ClaimedActions\DTOs\FinishedWorkDTO;
use App\Application\ClaimedActions\Params\ClaimedActionParams;
use App\Application\ClaimedActions\Services\ClaimedActionRunnerService;
use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\ContactSubmission\Resolvers\ExistingConversationResolver;
use App\Application\ContactSubmission\Services\ContactSubmissionFailureAlertService;
use App\Application\ContactSubmission\Services\EmailValidationNoteService;
use App\Application\ContactSubmission\Transformers\ContactSubmissionToConversationCommandTransformer;
use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Events\ContactFormProcessedEvent;
use App\Domain\ContactSubmission\Exceptions\ActionTypeMismatchException;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\FormReference;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Data\AbstractDataException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use RuntimeException;

final readonly class ProcessContactSubmissionUseCase
{
    public function __construct(
        private ContactSubmissionRepositoryInterface $submissionRepository,
        private ContactSubmissionActionRepositoryInterface $actionRepository,
        private ConversationWriteClientInterface $helpScoutClient,
        private ContactSubmissionToConversationCommandTransformer $transformer,
        private EmailValidationNoteService $emailValidationNote,
        private LoggerInterface $logger,
        private Dispatcher $eventDispatcher,
        private ClaimedActionRunnerService $runner,
        private ContactSubmissionFailureAlertService $failureAlert,
        private ExistingConversationResolver $existingConversation,
    ) {}

    /**
     * @throws ActionTypeMismatchException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws PermanentApiFailure
     * @throws AbstractDataException
     * @throws RuntimeException
     */
    public function execute(string $submissionId, string $actionId): void
    {
        $this->logger->info('Processing contact submission', self::logContext($submissionId, $actionId));

        $this->actionRepository->findActionType($actionId)?->mustBe(ActionType::HelpScout, $actionId);

        $this->runner->run(
            new ClaimedActionParams(
                $this->actionRepository,
                $actionId,
                'Contact submission',
                self::logContext($submissionId, $actionId),
                fn(string $cause) => $this->failureAlert->send($submissionId, $cause),
            ),
            fn(ActionClaimDTO $claim): FinishedWorkDTO => $this->openConversation($submissionId, $actionId, $claim),
        );
    }

    /**
     * @throws RecordNotFoundException
     * @throws MalformedStoredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws UnexpectedApiResultException
     * @throws InsufficientDataException
     */
    private function openConversation(string $submissionId, string $actionId, ActionClaimDTO $claim): FinishedWorkDTO
    {
        $submission = $this->submissionRepository->findById($submissionId);
        $conversationId = $this->conversationIdFor($submissionId, $actionId, $claim, $submission);

        return new FinishedWorkDTO(
            $conversationId,
            fn() => $this->notifyProcessed($submission, $submissionId, (int) $conversationId),
        );
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws UnexpectedApiResultException
     * @throws InsufficientDataException
     */
    private function conversationIdFor(string $submissionId, string $actionId, ActionClaimDTO $claim, ContactSubmission $submission): string
    {
        return $claim->externalId
            ?? $this->existingConversation->resolve($submissionId, $actionId, $claim, $submission)
            ?? (string) $this->helpScoutClient->createConversationFromCustomer(
                $this->transformer->transform($submission, FormReference::fromSubmissionId($submissionId)),
            );
    }

    /**
     * @throws RuntimeException
     */
    private function notifyProcessed(ContactSubmission $submission, string $submissionId, int $conversationId): void
    {
        $this->eventDispatcher->dispatch(new ContactFormProcessedEvent(
            submissionId: $submissionId,
            conversationId: IntId::from($conversationId),
            customerName: $submission->form->name,
            customerEmail: $submission->form->email,
        ));

        $this->emailValidationNote->addIfInvalid($submission->form->email, $conversationId);
    }

    /**
     * @return array{submission_id: string, action_id: string}
     */
    private static function logContext(string $submissionId, string $actionId): array
    {
        return ['submission_id' => $submissionId, 'action_id' => $actionId];
    }
}
