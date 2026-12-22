<?php

declare(strict_types=1);

namespace App\Application\HelpScout\Queries;

use App\Application\HelpScout\Queries\Conversation\Enums\SortField;
use App\Application\HelpScout\Queries\Conversation\Enums\SortOrder;
use DateTimeImmutable;
use DateTimeZone;
use Webmozart\Assert\Assert;

final readonly class ConversationQueryParams
{
    private const string CACHE_PREFIX = 'helpscout:conversations';

    private const int DEFAULT_TTL_SECONDS = 300;

    private const string QUERY_SAFE_CALL_SID_PATTERN = '/^[A-Za-z0-9]+$/D';

    private function __construct(
        public string $queryName,
        public int $ttlSeconds,
        public ?int $agentId = null,
        public ?string $status = null,
        public ?string $tag = null,
        public ?int $mailboxId = null,
        public ?string $query = null,
        public ?SortField $sortField = null,
        public ?SortOrder $sortOrder = null,
    ) {}

    public function getCacheKey(): string
    {
        $params = \array_filter([
            'agent' => $this->agentId,
            'status' => $this->status,
            'tag' => $this->tag,
            'mailbox' => $this->mailboxId,
            'query' => ($this->query !== null) ? \hash('xxh3', $this->query) : null,
            'sort' => $this->sortField?->value,
            'order' => $this->sortOrder?->value,
        ], static fn(mixed $v): bool => $v !== null);

        $paramString = ($params !== []) ? (':' . \http_build_query($params)) : '';

        return self::CACHE_PREFIX . ":{$this->queryName}{$paramString}";
    }

    public static function assigned(int $agentId): self
    {
        return new self(
            queryName: 'assigned',
            ttlSeconds: self::DEFAULT_TTL_SECONDS,
            agentId: $agentId,
            status: 'active,pending',
        );
    }

    public static function todos(int $agentId): self
    {
        return new self(
            queryName: 'todos',
            ttlSeconds: self::DEFAULT_TTL_SECONDS,
            agentId: $agentId,
            status: 'active,pending,closed',
            tag: 'server to-do',
        );
    }

    public static function negativeReviews(): self
    {
        return new self(
            queryName: 'negative-reviews',
            ttlSeconds: self::DEFAULT_TTL_SECONDS,
            status: 'active',
            tag: 'feedback-review-negative',
        );
    }

    /**
     * @param list<string> $priorityTags
     * @param list<string> $excludedTags
     */
    public static function latePriority(
        int $mailboxId,
        array $priorityTags,
        array $excludedTags,
        int $thresholdHours,
    ): self {
        return new self(
            queryName: 'late-priority',
            ttlSeconds: self::DEFAULT_TTL_SECONDS,
            status: 'active',
            tag: \implode(',', $priorityTags),
            mailboxId: $mailboxId,
            query: self::buildWaitingQuery($thresholdHours, $excludedTags),
            sortField: SortField::WaitingSince,
            sortOrder: SortOrder::Asc,
        );
    }

    /**
     * @param list<string> $excludedTags
     */
    public static function lateStandard(
        int $mailboxId,
        array $excludedTags,
        int $thresholdHours,
    ): self {
        return new self(
            queryName: 'late-standard',
            ttlSeconds: self::DEFAULT_TTL_SECONDS,
            status: 'active',
            mailboxId: $mailboxId,
            query: self::buildWaitingQuery($thresholdHours, $excludedTags),
            sortField: SortField::WaitingSince,
            sortOrder: SortOrder::Asc,
        );
    }

    public static function manuallyAssigned(string $assignedTag): self
    {
        return new self(
            queryName: 'manually-assigned',
            ttlSeconds: self::DEFAULT_TTL_SECONDS,
            status: 'active',
            tag: $assignedTag,
            sortField: SortField::WaitingSince,
            sortOrder: SortOrder::Asc,
        );
    }

    public static function contactFormRetry(QuerySafeEmailParams $email, DateTimeImmutable $createdSince, int $mailboxId): self
    {
        $since = $createdSince->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

        return new self(
            queryName: 'contact-form-retry',
            ttlSeconds: self::DEFAULT_TTL_SECONDS,
            status: 'all',
            mailboxId: $mailboxId,
            query: "(email:\"{$email->value}\" AND createdAt:[{$since} TO *])",
            sortField: SortField::CreatedAt,
            sortOrder: SortOrder::Desc,
        );
    }

    public static function inboundCallRetry(string $callSid, int $mailboxId): self
    {
        Assert::regex($callSid, self::QUERY_SAFE_CALL_SID_PATTERN, 'Call SID must be alphanumeric to search by it');

        return new self(
            queryName: 'inbound-call-retry',
            ttlSeconds: self::DEFAULT_TTL_SECONDS,
            status: 'all',
            mailboxId: $mailboxId,
            query: "(body:\"{$callSid}\")",
            sortField: SortField::CreatedAt,
            sortOrder: SortOrder::Asc,
        );
    }

    /**
     * @param list<string> $excludedTags
     */
    private static function buildWaitingQuery(int $thresholdHours, array $excludedTags): string
    {
        $timeFilter = "waitingSince:[* TO NOW-{$thresholdHours}HOUR]";

        if ($excludedTags === []) {
            return "({$timeFilter})";
        }

        $exclusions = \array_map(
            static fn(string $tag): string => "-tag:\"{$tag}\"",
            $excludedTags,
        );

        return "({$timeFilter} AND " . \implode(' AND ', $exclusions) . ')';
    }
}
