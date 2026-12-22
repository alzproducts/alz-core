<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Conversion\CallTracking\Resolvers;

use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\Conversion\CallTracking\Resolvers\ExistingCallConversationResolver;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ExistingCallConversationResolver::class)]
final class ExistingCallConversationResolverTest extends TestCase
{
    private const string CALL_SID = 'CA1234567890abcdef1234567890abcdef';

    private const string SUBJECT = 'Inbound call from +447900123456';

    private const int MAILBOX_ID = 321;

    private ContactConversationLookupInterface&MockInterface $lookup;

    private ExistingCallConversationResolver $resolver;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->lookup = Mockery::mock(ContactConversationLookupInterface::class);
        $this->resolver = new ExistingCallConversationResolver(
            $this->lookup,
            Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing(),
            self::MAILBOX_ID,
        );
    }

    #[Test]
    public function returns_the_first_conversation_with_the_call_subject(): void
    {
        $this->lookup->expects('findMatches')
            ->with(Mockery::on(static fn(ConversationQueryParams $p): bool => $p->query === '(body:"' . self::CALL_SID . '")'
                && $p->mailboxId === self::MAILBOX_ID))
            ->andReturn([
                self::conversation(776, 'Fwd: ' . self::SUBJECT),
                self::conversation(777, self::SUBJECT),
                self::conversation(778, self::SUBJECT),
            ]);

        self::assertSame(777, $this->resolver->resolve(self::CALL_SID, self::SUBJECT)?->value);
    }

    #[Test]
    public function returns_null_when_nothing_matches(): void
    {
        $this->lookup->expects('findMatches')->andReturn([]);

        self::assertNull($this->resolver->resolve(self::CALL_SID, self::SUBJECT));
    }

    #[Test]
    public function a_permanent_search_failure_returns_null_so_the_call_still_gets_a_conversation(): void
    {
        $this->lookup->expects('findMatches')->andThrow(new AuthenticationExpiredException('HelpScout', 'Invalid credentials'));

        self::assertNull($this->resolver->resolve(self::CALL_SID, self::SUBJECT));
    }

    #[Test]
    public function a_transient_search_failure_throws_so_the_job_retries_the_search(): void
    {
        $this->lookup->expects('findMatches')->andThrow(new ExternalServiceUnavailableException('HelpScout'));

        $this->expectException(ExternalServiceUnavailableException::class);

        $this->resolver->resolve(self::CALL_SID, self::SUBJECT);
    }

    private static function conversation(int $id, string $subject): Conversation
    {
        return new Conversation(
            id: $id,
            number: $id,
            subject: $subject,
            status: 'active',
            mailboxId: self::MAILBOX_ID,
            createdAt: new DateTimeImmutable('2026-12-01T10:00:00Z'),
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
