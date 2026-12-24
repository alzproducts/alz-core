<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\Resolvers;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\FormReference;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\PermanentApiFailure;
use Psr\Log\LoggerInterface;

final readonly class ExistingConversationResolver
{
    public function __construct(
        private ContactConversationLookupInterface $lookup,
        private LoggerInterface $logger,
        private int $mailboxId,
    ) {}

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function resolve(
        string $submissionId,
        string $actionId,
        ActionClaimDTO $claim,
        ContactSubmission $submission,
    ): ?string {
        if ($claim->attempts <= 1) {
            return null;
        }

        $conversationId = self::firstWithSubject($this->search($submissionId, $actionId), $submission->helpScoutSubject());

        $this->logger->info('Existing HelpScout conversation search finished', [
            'submission_id' => $submissionId,
            'action_id' => $actionId,
            'conversation_id' => $conversationId,
        ]);

        return $conversationId;
    }

    /**
     * @param list<Conversation> $conversations
     */
    private static function firstWithSubject(array $conversations, string $subject): ?string
    {
        foreach ($conversations as $conversation) {
            if ($conversation->subject === $subject) {
                return (string) $conversation->id;
            }
        }

        return null;
    }

    /**
     * intentional: a 401 is not re-minted here, keeping the search inside the job timeout.
     *
     * @return list<Conversation>
     *
     * @throws ExternalServiceUnavailableException
     */
    private function search(string $submissionId, string $actionId): array
    {
        try {
            return $this->lookup->findMatches(
                ConversationQueryParams::contactFormRetry(FormReference::fromSubmissionId($submissionId), $this->mailboxId),
            );
        } catch (PermanentApiFailure $e) {
            $this->logger->warning('Existing HelpScout conversation search failed', [
                'submission_id' => $submissionId,
                'action_id' => $actionId,
                'exception_class' => $e::class,
            ]);

            return [];
        }
    }
}
