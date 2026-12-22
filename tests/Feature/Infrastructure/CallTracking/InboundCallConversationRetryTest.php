<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\CallTracking;

use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Application\Conversion\CallTracking\UseCases\ProcessInboundCallUseCase;
use App\Application\HelpScout\Commands\CreateCustomerConversationCommand;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProcessInboundCallUseCase::class)]
final class InboundCallConversationRetryTest extends TestCase
{
    use DatabaseTransactions;

    private const string CALL_SID = 'CA1234567890abcdef1234567890abcdef';

    private const string OTHER_CALL_SID = 'CAfedcba0987654321fedcba0987654321';

    private const string CALLER = '+447900123456';

    private const string TRACKING_NUMBER = '+441632960778';

    /** @var ConversationWriteClientInterface&ContactConversationLookupInterface&object{conversations: array<int, CreateCustomerConversationCommand>, loseNextResponse: bool} */
    private ConversationWriteClientInterface&ContactConversationLookupInterface $helpScout;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->helpScout = new class implements ContactConversationLookupInterface, ConversationWriteClientInterface {
            /** @var array<int, CreateCustomerConversationCommand> */
            public array $conversations = [];

            public bool $loseNextResponse = false;

            #[Override]
            public function createConversationFromCustomer(CreateCustomerConversationCommand $command): int
            {
                $id = 9001 + \count($this->conversations);
                $this->conversations[$id] = $command;

                if ($this->loseNextResponse) {
                    $this->loseNextResponse = false;

                    throw new ExternalServiceUnavailableException('HelpScout');
                }

                return $id;
            }

            #[Override]
            public function addNoteToConversation(IntId $conversationId, string $noteText, IntId $userId): void {}

            #[Override]
            public function findMatches(ConversationQueryParams $params): array
            {
                \preg_match('/^\(body:"(\w+)"\)$/', (string) $params->query, $matches);
                $matching = \array_filter(
                    $this->conversations,
                    static fn(CreateCustomerConversationCommand $command): bool => \str_contains($command->htmlBody, $matches[1]),
                );

                return \array_map(
                    static fn(int $id, CreateCustomerConversationCommand $command): Conversation => new Conversation(
                        id: $id,
                        number: $id,
                        subject: $command->subject,
                        status: 'active',
                        mailboxId: 1,
                        createdAt: new DateTimeImmutable(),
                        updatedAt: null,
                        userUpdatedAt: null,
                        customerWaitingSince: null,
                        snooze: null,
                        tags: [],
                        customer: null,
                        assignee: null,
                    ),
                    \array_keys($matching),
                    \array_values($matching),
                );
            }
        };

        $this->app->instance(ConversationWriteClientInterface::class, $this->helpScout);
        $this->app->instance(ContactConversationLookupInterface::class, $this->helpScout);
    }

    #[Test]
    public function a_retry_after_a_lost_create_response_links_the_first_conversation(): void
    {
        $this->helpScout->loseNextResponse = true;

        try {
            $this->process(self::CALL_SID);
            self::fail('Expected the lost response to surface');
        } catch (ExternalServiceUnavailableException) {
            self::assertNull($this->linkedConversationId(self::CALL_SID));
        }

        $this->process(self::CALL_SID);

        self::assertSame([9001], \array_keys($this->helpScout->conversations));
        self::assertSame(9001, $this->linkedConversationId(self::CALL_SID));
    }

    #[Test]
    public function a_retry_after_a_crash_before_the_id_was_stored_links_the_first_conversation(): void
    {
        $this->process(self::CALL_SID);
        DB::table('customer_service.call_tracking_calls')
            ->where('call_sid', self::CALL_SID)
            ->update(['helpscout_conversation_id' => null]);

        $this->process(self::CALL_SID);

        self::assertSame([9001], \array_keys($this->helpScout->conversations));
        self::assertSame(9001, $this->linkedConversationId(self::CALL_SID));
    }

    #[Test]
    public function a_retry_does_not_adopt_the_conversation_of_another_call_from_the_same_caller(): void
    {
        $this->process(self::OTHER_CALL_SID);
        DB::table('customer_service.call_tracking_calls')->insert([
            'call_sid' => self::CALL_SID,
            'tracking_number_dialled' => self::TRACKING_NUMBER,
            'caller_phone_number' => self::CALLER,
            'call_status' => 'initiated',
        ]);

        $this->process(self::CALL_SID);

        self::assertSame(9001, $this->linkedConversationId(self::OTHER_CALL_SID));
        self::assertSame(9002, $this->linkedConversationId(self::CALL_SID));
    }

    private function process(string $callSid): void
    {
        $this->app->make(ProcessInboundCallUseCase::class)->execute($callSid, self::CALLER, self::TRACKING_NUMBER);
    }

    private function linkedConversationId(string $callSid): ?int
    {
        $id = DB::table('customer_service.call_tracking_calls')->where('call_sid', $callSid)->value('helpscout_conversation_id');

        return $id === null ? null : (int) $id;
    }
}
