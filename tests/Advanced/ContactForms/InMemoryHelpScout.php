<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Application\HelpScout\Commands\CreateCustomerConversationCommand;
use App\Application\HelpScout\Queries\Conversation\Enums\SortOrder;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\ValueObjects\IntId;
use LogicException;
use Override;

/**
 * Holds the tickets and searches their text, as HelpScout does.
 */
final class InMemoryHelpScout implements ContactConversationLookupInterface, ConversationWriteClientInterface
{
    private const string BODY_SEARCH_PATTERN = '/^\(body:"([^"]+)"\)$/D';

    /**
     * @var array<int, array{subject: string, text: string, createdAt: int}> by ticket id, oldest first
     */
    private array $tickets = [];

    public function __construct(
        private readonly SimulatedClock $clock,
        private readonly FaultSwitch $faults,
    ) {}

    #[Override]
    public function findMatches(ConversationQueryParams $params): array
    {
        $this->faults->dieAt(Fault::WorkerDiesBeforeSearch);
        $this->faults->loseHelpScoutAt(Fault::HelpScoutDownAtSearch);
        $matches = $this->ticketsHolding(self::searchedText($params));
        $this->faults->dieAt(Fault::WorkerDiesAfterSearch);

        return $params->sortOrder === SortOrder::Desc ? \array_reverse($matches) : $matches;
    }

    #[Override]
    public function createConversationFromCustomer(CreateCustomerConversationCommand $command): int
    {
        $this->faults->dieAt(Fault::WorkerDiesBeforeCreate);
        $this->faults->loseHelpScoutAt(Fault::HelpScoutDownAtCreate);

        $id = $this->ticketCount() + 1;
        $this->tickets[$id] = ['subject' => $command->subject, 'text' => $command->htmlBody, 'createdAt' => $this->clock->now()];

        $this->faults->loseHelpScoutAt(Fault::ReplyLostAtCreate);
        $this->faults->dieAt(Fault::WorkerDiesAfterCreate);

        return $id;
    }

    #[Override]
    public function addNoteToConversation(IntId $conversationId, string $noteText, IntId $userId): void
    {
        throw new LogicException('Every email address here is deliverable, so no ticket gets a note');
    }

    public function ticketCount(): int
    {
        return \count($this->tickets);
    }

    public function ticketText(string $id): ?string
    {
        return $this->tickets[(int) $id]['text'] ?? null;
    }

    private static function searchedText(ConversationQueryParams $params): string
    {
        $query = $params->query ?? '';
        if (\preg_match(self::BODY_SEARCH_PATTERN, $query, $match) !== 1) {
            throw new LogicException("This HelpScout searches ticket text only, not: {$query}");
        }

        return $match[1];
    }

    /**
     * @return list<Conversation>
     */
    private function ticketsHolding(string $text): array
    {
        $found = [];
        foreach ($this->tickets as $id => $ticket) {
            if (\str_contains($ticket['text'], $text)) {
                $found[] = self::conversation($id, $ticket['subject'], $ticket['createdAt']);
            }
        }

        return $found;
    }

    private static function conversation(int $id, string $subject, int $createdAt): Conversation
    {
        return new Conversation(
            id: $id,
            number: $id,
            subject: $subject,
            status: 'active',
            mailboxId: 1,
            createdAt: SimulatedClock::dateAt($createdAt),
            updatedAt: null,
            userUpdatedAt: null,
            customerWaitingSince: null,
            snooze: null,
            tags: [],
            customer: null,
            assignee: null,
        );
    }
}
