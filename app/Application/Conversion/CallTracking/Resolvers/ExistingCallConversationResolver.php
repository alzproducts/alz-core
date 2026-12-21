<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\Resolvers;

use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\CustomerService\ValueObjects\Conversation;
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
     * @throws ExternalServiceUnavailableException
     */
    public function resolve(string $callSid, string $subject): ?IntId
    {
        foreach ($this->search($callSid) as $conversation) {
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

    /**
     * A permanent failure falls back to creating, as ExistingConversationResolver does: the search would
     * fail again on every retry, and a call with no ticket is worse than a duplicate. A transient failure
     * still throws, so the job retries the search.
     *
     * @return list<Conversation>
     *
     * @throws ExternalServiceUnavailableException
     */
    private function search(string $callSid): array
    {
        try {
            return $this->lookup->findMatches(ConversationQueryParams::inboundCallRetry($callSid, $this->mailboxId));
        } catch (PermanentApiFailure $e) {
            $this->logger->warning('Existing HelpScout conversation search failed for inbound call', [
                'call_sid' => $callSid,
                'exception_class' => $e::class,
            ]);

            return [];
        }
    }
}
