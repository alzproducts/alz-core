<?php

declare(strict_types=1);

namespace Tests\Unit\Application\HelpScout\Queries;

use App\Application\HelpScout\Queries\Conversation\Enums\SortField;
use App\Application\HelpScout\Queries\Conversation\Enums\SortOrder;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Application\HelpScout\Queries\QuerySafeEmailParams;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ConversationQueryParams::class)]
#[CoversClass(QuerySafeEmailParams::class)]
final class ConversationQueryParamsTest extends TestCase
{
    #[Test]
    public function assigned_creates_params_with_agent_id(): void
    {
        $params = ConversationQueryParams::assigned(agentId: 12345);

        $this->assertSame(12345, $params->agentId);
    }

    #[Test]
    public function assigned_sets_status_to_active_pending(): void
    {
        $params = ConversationQueryParams::assigned(agentId: 100);

        $this->assertSame('active,pending', $params->status);
    }

    #[Test]
    public function assigned_sets_query_name(): void
    {
        $params = ConversationQueryParams::assigned(agentId: 100);

        $this->assertSame('assigned', $params->queryName);
    }

    #[Test]
    public function assigned_sets_default_ttl(): void
    {
        $params = ConversationQueryParams::assigned(agentId: 100);

        $this->assertSame(300, $params->ttlSeconds);
    }

    #[Test]
    public function assigned_does_not_set_tag_or_mailbox(): void
    {
        $params = ConversationQueryParams::assigned(agentId: 100);

        $this->assertNull($params->tag);
        $this->assertNull($params->mailboxId);
        $this->assertNull($params->query);
        $this->assertNull($params->sortField);
        $this->assertNull($params->sortOrder);
    }

    #[Test]
    public function todos_creates_params_with_agent_id_and_tag(): void
    {
        $params = ConversationQueryParams::todos(agentId: 67890);

        $this->assertSame(67890, $params->agentId);
        $this->assertSame('server to-do', $params->tag);
    }

    #[Test]
    public function todos_sets_status_including_closed(): void
    {
        $params = ConversationQueryParams::todos(agentId: 100);

        $this->assertSame('active,pending,closed', $params->status);
    }

    #[Test]
    public function todos_sets_query_name(): void
    {
        $params = ConversationQueryParams::todos(agentId: 100);

        $this->assertSame('todos', $params->queryName);
    }

    #[Test]
    public function negative_reviews_creates_params_without_agent_id(): void
    {
        $params = ConversationQueryParams::negativeReviews();

        $this->assertNull($params->agentId);
    }

    #[Test]
    public function negative_reviews_sets_tag(): void
    {
        $params = ConversationQueryParams::negativeReviews();

        $this->assertSame('feedback-review-negative', $params->tag);
    }

    #[Test]
    public function negative_reviews_sets_status_to_active_only(): void
    {
        $params = ConversationQueryParams::negativeReviews();

        $this->assertSame('active', $params->status);
    }

    #[Test]
    public function negative_reviews_sets_query_name(): void
    {
        $params = ConversationQueryParams::negativeReviews();

        $this->assertSame('negative-reviews', $params->queryName);
    }

    #[Test]
    public function late_priority_creates_params_with_mailbox_id(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 99999,
            priorityTags: ['urgent'],
            excludedTags: [],
            thresholdHours: 24,
        );

        $this->assertSame(99999, $params->mailboxId);
    }

    #[Test]
    public function late_priority_sets_tag_from_priority_tags(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 100,
            priorityTags: ['urgent', 'priority', 'vip'],
            excludedTags: [],
            thresholdHours: 4,
        );

        $this->assertSame('urgent,priority,vip', $params->tag);
    }

    #[Test]
    public function late_priority_sets_sort_field_and_order(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 100,
            priorityTags: ['urgent'],
            excludedTags: [],
            thresholdHours: 12,
        );

        $this->assertSame(SortField::WaitingSince, $params->sortField);
        $this->assertSame(SortOrder::Asc, $params->sortOrder);
    }

    #[Test]
    public function late_priority_builds_query_with_waiting_filter(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 100,
            priorityTags: ['urgent'],
            excludedTags: [],
            thresholdHours: 24,
        );

        $this->assertStringContainsString('waitingSince:[* TO NOW-24HOUR]', $params->query);
    }

    #[Test]
    public function late_priority_builds_query_with_excluded_tags(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 100,
            priorityTags: ['urgent'],
            excludedTags: ['spam', 'on-hold'],
            thresholdHours: 24,
        );

        $this->assertStringContainsString('-tag:"spam"', $params->query);
        $this->assertStringContainsString('-tag:"on-hold"', $params->query);
        $this->assertStringContainsString(' AND ', $params->query);
    }

    #[Test]
    public function late_priority_sets_status_to_active(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 100,
            priorityTags: ['urgent'],
            excludedTags: [],
            thresholdHours: 24,
        );

        $this->assertSame('active', $params->status);
    }

    #[Test]
    public function late_priority_sets_query_name(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 100,
            priorityTags: ['urgent'],
            excludedTags: [],
            thresholdHours: 24,
        );

        $this->assertSame('late-priority', $params->queryName);
    }

    #[Test]
    public function late_standard_creates_params_with_mailbox_id(): void
    {
        $params = ConversationQueryParams::lateStandard(
            mailboxId: 88888,
            excludedTags: [],
            thresholdHours: 48,
        );

        $this->assertSame(88888, $params->mailboxId);
    }

    #[Test]
    public function late_standard_does_not_set_tag(): void
    {
        $params = ConversationQueryParams::lateStandard(
            mailboxId: 100,
            excludedTags: [],
            thresholdHours: 48,
        );

        $this->assertNull($params->tag);
    }

    #[Test]
    public function late_standard_builds_query_with_waiting_filter(): void
    {
        $params = ConversationQueryParams::lateStandard(
            mailboxId: 100,
            excludedTags: [],
            thresholdHours: 72,
        );

        $this->assertStringContainsString('waitingSince:[* TO NOW-72HOUR]', $params->query);
    }

    #[Test]
    public function late_standard_sets_query_name(): void
    {
        $params = ConversationQueryParams::lateStandard(
            mailboxId: 100,
            excludedTags: [],
            thresholdHours: 48,
        );

        $this->assertSame('late-standard', $params->queryName);
    }

    #[Test]
    public function manually_assigned_creates_params_with_tag(): void
    {
        $params = ConversationQueryParams::manuallyAssigned(assignedTag: 'server to-do');

        $this->assertSame('server to-do', $params->tag);
    }

    #[Test]
    public function manually_assigned_does_not_set_mailbox_id(): void
    {
        $params = ConversationQueryParams::manuallyAssigned(assignedTag: 'assigned');

        $this->assertNull($params->mailboxId);
        $this->assertNull($params->agentId);
    }

    #[Test]
    public function manually_assigned_sets_sort_field_and_order(): void
    {
        $params = ConversationQueryParams::manuallyAssigned(assignedTag: 'handling');

        $this->assertSame(SortField::WaitingSince, $params->sortField);
        $this->assertSame(SortOrder::Asc, $params->sortOrder);
    }

    #[Test]
    public function manually_assigned_sets_query_name(): void
    {
        $params = ConversationQueryParams::manuallyAssigned(assignedTag: 'handling');

        $this->assertSame('manually-assigned', $params->queryName);
    }

    #[Test]
    public function contact_form_retry_builds_the_email_and_created_at_query(): void
    {
        $params = ConversationQueryParams::contactFormRetry(
            email: self::email('jane.doe@example.com'),
            createdSince: new DateTimeImmutable('2024-01-15T09:59:00Z'),
            mailboxId: 321,
        );

        $this->assertSame('(email:"jane.doe@example.com" AND createdAt:[2024-01-15T09:59:00Z TO *])', $params->query);
        $this->assertSame('all', $params->status);
        $this->assertSame(321, $params->mailboxId);
        $this->assertSame(SortField::CreatedAt, $params->sortField);
        $this->assertSame(SortOrder::Desc, $params->sortOrder);
        $this->assertSame('contact-form-retry', $params->queryName);
        $this->assertNull($params->tag);
        $this->assertNull($params->agentId);
    }

    #[Test]
    public function inbound_call_retry_searches_every_status_for_the_call_sid_in_the_body(): void
    {
        $params = ConversationQueryParams::inboundCallRetry('CA1234567890abcdef1234567890abcdef', 321);

        $this->assertSame('(body:"CA1234567890abcdef1234567890abcdef")', $params->query);
        $this->assertSame('all', $params->status);
        $this->assertSame(321, $params->mailboxId);
        $this->assertSame(SortField::CreatedAt, $params->sortField);
        $this->assertSame(SortOrder::Asc, $params->sortOrder);
    }

    #[Test]
    public function inbound_call_retry_rejects_a_call_sid_that_could_break_out_of_the_query(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ConversationQueryParams::inboundCallRetry('CA1" OR subject:"x', 321);
    }

    #[Test]
    public function contact_form_retry_converts_created_since_to_utc(): void
    {
        $params = ConversationQueryParams::contactFormRetry(
            email: self::email('jane@example.com'),
            createdSince: new DateTimeImmutable('2024-07-01 11:00:30', new DateTimeZone('Europe/London')),
            mailboxId: 1,
        );

        $this->assertStringContainsString('createdAt:[2024-07-01T10:00:30Z TO *]', $params->query);
    }

    #[Test]
    #[DataProvider('allowedEmails')]
    public function contact_form_retry_accepts_dot_atom_emails(string $email): void
    {
        $params = ConversationQueryParams::contactFormRetry(self::email($email), new DateTimeImmutable('2024-01-15T09:59:00Z'), 1);

        $this->assertStringStartsWith("(email:\"{$email}\" AND ", $params->query);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowedEmails(): array
    {
        return [
            'plain' => ['jane@example.com'],
            'dots, plus and apostrophe' => ["o'brien.j+web@mail.example.co.uk"],
            'every atext symbol' => ['a!#$%&\'*+/=?^_`{|}~-z@example.com'],
            'hyphenated domain' => ['jane@my-shop.example'],
        ];
    }

    #[Test]
    #[DataProvider('rejectedEmails')]
    public function an_email_outside_the_allowlist_is_not_query_safe(string $email): void
    {
        $this->assertNull(QuerySafeEmailParams::tryFrom($email));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rejectedEmails(): array
    {
        return [
            'double quote' => ['ja"ne@example.com'],
            'query break-out' => ['x@example.com" OR email:"y@example.com'],
            'backslash' => ['ja\\ne@example.com'],
            'space' => ['ja ne@example.com'],
            'parentheses' => ['ja(ne)@example.com'],
            'colon' => ['ja:ne@example.com'],
            'square bracket in domain' => ['jane@[127.0.0.1]'],
            'underscore in domain' => ['jane@ex_ample.com'],
            'two at signs' => ['jane@doe@example.com'],
            'empty local part' => ['@example.com'],
            'empty domain' => ['jane@'],
            'trailing newline' => ["jane@example.com\n"],
            'non-ascii' => ['jané@example.com'],
        ];
    }

    #[Test]
    public function get_cache_key_includes_prefix(): void
    {
        $params = ConversationQueryParams::assigned(agentId: 12345);

        $this->assertStringStartsWith('helpscout:conversations:', $params->getCacheKey());
    }

    #[Test]
    public function get_cache_key_includes_query_name(): void
    {
        $params = ConversationQueryParams::assigned(agentId: 12345);

        $this->assertStringContainsString(':assigned:', $params->getCacheKey());
    }

    #[Test]
    public function get_cache_key_includes_agent_id(): void
    {
        $params = ConversationQueryParams::assigned(agentId: 12345);

        $this->assertStringContainsString('agent=12345', $params->getCacheKey());
    }

    #[Test]
    public function get_cache_key_includes_status(): void
    {
        $params = ConversationQueryParams::assigned(agentId: 100);

        $this->assertStringContainsString('status=active%2Cpending', $params->getCacheKey());
    }

    #[Test]
    public function get_cache_key_includes_tag_when_set(): void
    {
        $params = ConversationQueryParams::todos(agentId: 100);

        $this->assertStringContainsString('tag=server+to-do', $params->getCacheKey());
    }

    #[Test]
    public function get_cache_key_includes_mailbox_when_set(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 99999,
            priorityTags: ['urgent'],
            excludedTags: [],
            thresholdHours: 24,
        );

        $this->assertStringContainsString('mailbox=99999', $params->getCacheKey());
    }

    #[Test]
    public function get_cache_key_hashes_query_string(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 100,
            priorityTags: ['urgent'],
            excludedTags: [],
            thresholdHours: 24,
        );

        $this->assertStringContainsString('query=', $params->getCacheKey());
        $this->assertStringNotContainsString('[* TO NOW-', $params->getCacheKey());
        $this->assertStringNotContainsString('HOUR]', $params->getCacheKey());
    }

    #[Test]
    public function get_cache_key_includes_sort_when_set(): void
    {
        $params = ConversationQueryParams::latePriority(
            mailboxId: 100,
            priorityTags: ['urgent'],
            excludedTags: [],
            thresholdHours: 24,
        );

        $this->assertStringContainsString('sort=waitingSince', $params->getCacheKey());
        $this->assertStringContainsString('order=asc', $params->getCacheKey());
    }

    #[Test]
    public function get_cache_key_is_deterministic(): void
    {
        $params1 = ConversationQueryParams::assigned(agentId: 12345);
        $params2 = ConversationQueryParams::assigned(agentId: 12345);

        $this->assertSame($params1->getCacheKey(), $params2->getCacheKey());
    }

    #[Test]
    public function get_cache_key_differs_by_agent_id(): void
    {
        $params1 = ConversationQueryParams::assigned(agentId: 111);
        $params2 = ConversationQueryParams::assigned(agentId: 222);

        $this->assertNotSame($params1->getCacheKey(), $params2->getCacheKey());
    }

    #[Test]
    public function get_cache_key_differs_by_query_type(): void
    {
        $params1 = ConversationQueryParams::assigned(agentId: 100);
        $params2 = ConversationQueryParams::todos(agentId: 100);

        $this->assertNotSame($params1->getCacheKey(), $params2->getCacheKey());
    }

    #[Test]
    public function negative_reviews_cache_key_has_no_agent(): void
    {
        $params = ConversationQueryParams::negativeReviews();

        $this->assertStringNotContainsString('agent=', $params->getCacheKey());
    }

    private static function email(string $email): QuerySafeEmailParams
    {
        $queryEmail = QuerySafeEmailParams::tryFrom($email);
        self::assertNotNull($queryEmail);

        return $queryEmail;
    }
}
