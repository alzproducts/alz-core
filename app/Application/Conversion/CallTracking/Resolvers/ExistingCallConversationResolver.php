<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\Resolvers;

use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class ExistingCallConversationResolver
{
    public function __construct(
        private ContactConversationLookupInterface $lookup,
        private LoggerInterface $logger,
        private int $mailboxId,
    ) {}

    /**
     * Any failed search throws as retryable: creating without an answer could open a second conversation.
     *
     * @throws ExternalServiceUnavailableException
     */
    public function resolve(string $callSid, string $subject): ?IntId
    {
        try {
            $conversations = $this->lookup->findMatches(ConversationQueryParams::inboundCallRetry($callSid, $this->mailboxId));
        } catch (PermanentApiFailure $e) {
            throw new ExternalServiceUnavailableException($e->serviceName, previous: $e);
        }

        foreach ($conversations as $conversation) {
            if ($conversation->subject === $subject) {
                $this->logger->info('Existing HelpScout conversation found for inbound call', [
                    'call_sid' => $callSid,
                    'helpscout_conversation_id' => $conversation->id,
                ]);

                return IntId::from($conversation->id);
            }
        }

        return null;
    }
}
