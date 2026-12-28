<?php

declare(strict_types=1);

namespace Tests\Unit\Application\ContactSubmission\Resolvers;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\ContactSubmission\Resolvers\ExistingConversationResolver;
use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\HelpScout\Queries\Conversation\Enums\SortField;
use App\Application\HelpScout\Queries\Conversation\Enums\SortOrder;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\ContactSubmission\ValueObjects\ConsentStatus;
use App\Domain\ContactSubmission\ValueObjects\ContactFormData;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\ContactSubmission\ValueObjects\SubmissionContext;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(ExistingConversationResolver::class)]
final class ExistingConversationResolverTest extends TestCase
{
    private const string SUBMISSION_ID = '0b7e4c1a-5d2f-4e8b-9a63-7c1d2e3f4a5b';

    private const string ACTION_ID = 'action-uuid-456';

    private const int MAILBOX_ID = 321;

    private const string ACTION_CREATED_AT = '2024-01-15T10:00:00Z';

    private ContactConversationLookupInterface&MockInterface $lookup;

    private LoggerInterface&MockInterface $logger;

    private ExistingConversationResolver $resolver;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->lookup = Mockery::mock(ContactConversationLookupInterface::class);
        $this->logger = Mockery::mock(LoggerInterface::class)->shouldIgnoreMissing();

        $this->resolver = new ExistingConversationResolver(
            $this->lookup,
            $this->logger,
            self::MAILBOX_ID,
        );
    }

    #[Test]
    public function a_first_attempt_returns_null_without_a_search(): void
    {
        $this->lookup->shouldNotReceive('findMatches');

        self::assertNull($this->resolve(attempts: 1));
    }

    #[Test]
    public function a_retry_finds_the_ticket_by_its_form_reference(): void
    {
        $this->lookup->expects('findMatches')
            ->with(Mockery::on(static fn(ConversationQueryParams $p): bool => $p->query === '(body:"0b7e4c1a5d2f4e8b9a637c1d2e3f4a5b")'
                && $p->status === 'all'
                && $p->mailboxId === self::MAILBOX_ID
                && $p->sortField === SortField::CreatedAt
                && $p->sortOrder === SortOrder::Asc))
            ->andReturn([
                self::conversation(776, subject: 'Re: [Other] Contact Us Form'),
                self::conversation(777),
                self::conversation(778),
            ]);

        self::assertSame('777', $this->resolve());
    }

    #[Test]
    public function a_ticket_with_another_subject_is_ignored(): void
    {
        $this->lookup->expects('findMatches')->andReturn([self::conversation(777, subject: '[Other] Contact Us Form (2)')]);

        self::assertNull($this->resolve());
    }

    #[Test]
    public function a_retry_with_no_ticket_returns_null(): void
    {
        $this->lookup->expects('findMatches')->andReturn([]);

        self::assertNull($this->resolve());
    }

    #[Test]
    public function a_permanent_search_failure_logs_a_warning_and_returns_null(): void
    {
        $this->lookup->expects('findMatches')->andThrow(new AuthenticationExpiredException('HelpScout', 'Invalid credentials'));
        $this->logger->expects('warning')->with('Existing HelpScout conversation search failed', [
            'submission_id' => self::SUBMISSION_ID,
            'action_id' => self::ACTION_ID,
            'exception_class' => AuthenticationExpiredException::class,
        ]);

        self::assertNull($this->resolve());
    }

    #[Test]
    public function a_transient_search_failure_propagates(): void
    {
        $exception = new ExternalServiceUnavailableException('HelpScout');
        $this->lookup->expects('findMatches')->andThrow($exception);

        $this->expectExceptionObject($exception);

        $this->resolve();
    }

    #[Test]
    public function an_invalid_request_failure_returns_null(): void
    {
        $this->lookup->expects('findMatches')->andThrow(new InvalidApiRequestException('HelpScout', 'Invalid request parameters'));

        self::assertNull($this->resolve());
    }

    private function resolve(int $attempts = 2): ?string
    {
        return $this->resolver->resolve(
            self::SUBMISSION_ID,
            self::ACTION_ID,
            new ActionClaimDTO(
                token: 'claim-token',
                attempts: $attempts,
                externalId: null,
                createdAt: new DateTimeImmutable(self::ACTION_CREATED_AT),
            ),
            self::submission(),
        );
    }

    private static function submission(): ContactSubmission
    {
        return new ContactSubmission(
            form: new ContactFormData(name: 'Jane Doe', email: 'jane@example.com', reason: ContactReason::Other, message: 'Hello'),
            consent: ConsentStatus::denied(),
            attribution: MarketingAttribution::empty(),
            context: new SubmissionContext(clientTimestamp: new DateTimeImmutable(self::ACTION_CREATED_AT), ipAddress: '127.0.0.1'),
        );
    }

    private static function conversation(int $id, ?string $subject = null): Conversation
    {
        return new Conversation(
            id: $id,
            number: $id + 1000,
            subject: $subject ?? self::submission()->helpScoutSubject(),
            status: 'closed',
            mailboxId: self::MAILBOX_ID,
            createdAt: new DateTimeImmutable('2024-01-15T10:00:05Z'),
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
