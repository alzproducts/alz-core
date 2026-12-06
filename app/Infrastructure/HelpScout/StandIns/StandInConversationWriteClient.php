<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\StandIns;

use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Application\HelpScout\Commands\CreateCustomerConversationCommand;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Integrations\StandInCallLogger;
use Random\RandomException;

final readonly class StandInConversationWriteClient implements ConversationWriteClientInterface
{
    private const int FAKE_CONVERSATION_ID_MIN = 100_000_000;

    private const int FAKE_CONVERSATION_ID_MAX = 999_999_999;

    public function __construct(private StandInCallLogger $logger) {}

    public function createConversationFromCustomer(CreateCustomerConversationCommand $command): int
    {
        $conversationId = self::fakeConversationId();

        $this->logger->record(StandInCallLogger::HELPSCOUT, 'createConversationFromCustomer', [
            'mailbox' => $command->mailbox->name,
            'conversation_id' => $conversationId,
        ]);

        return $conversationId;
    }

    public function addNoteToConversation(IntId $conversationId, string $noteText, IntId $userId): void
    {
        $this->logger->record(StandInCallLogger::HELPSCOUT, 'addNoteToConversation', [
            'conversation_id' => $conversationId->value,
            'user_id' => $userId->value,
        ]);
    }

    private static function fakeConversationId(): int
    {
        try {
            return \random_int(self::FAKE_CONVERSATION_ID_MIN, self::FAKE_CONVERSATION_ID_MAX);
        } catch (RandomException) {
            return self::FAKE_CONVERSATION_ID_MIN;
        }
    }
}
