<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\HelpScout;

use App\Infrastructure\HelpScout\Responses\ConversationResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ConversationResponse::class)]
#[Group('unit')]
final class ConversationResponseTest extends TestCase
{
    #[Test]
    public function it_parses_a_conversation_payload_with_no_subject_key(): void
    {
        $response = ConversationResponse::from($this->payload());

        $this->assertNull($response->subject);
        $this->assertNull($response->toDomain()->subject);
    }

    #[Test]
    public function it_keeps_the_subject_when_the_payload_has_one(): void
    {
        $response = ConversationResponse::from($this->payload(['subject' => 'Order inquiry']));

        $this->assertSame('Order inquiry', $response->toDomain()->subject);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'id' => 1,
            'number' => 1001,
            'status' => 'active',
            'type' => 'email',
            'mailboxId' => 100,
            'folderId' => null,
            'createdAt' => '2024-12-14T10:00:00Z',
            'updatedAt' => null,
            'userUpdatedAt' => null,
            'closedAt' => null,
            'primaryCustomer' => null,
            'assignee' => null,
            'customerWaitingSince' => null,
            'snooze' => null,
            'tags' => [],
            'preview' => null,
            'threads' => null,
            ...$overrides,
        ];
    }
}
