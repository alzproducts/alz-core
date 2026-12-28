<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Clients;

use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\Contracts\HelpScout\ConversationsClientInterface;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\CustomerService\ValueObjects\Conversation as DomainConversation;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\HelpScout\HelpScoutHttpTransport;
use App\Infrastructure\HelpScout\HelpScoutResponseParser;
use App\Infrastructure\HelpScout\Responses\ConversationResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Override;

final readonly class ConversationsClient implements ConversationsClientInterface, ContactConversationLookupInterface
{
    private const string ENDPOINT = '/conversations';

    public const int LOOKUP_TIMEOUT_SECONDS = 10;

    public const int MAX_PAGES_PER_QUERY = 10;

    public function __construct(
        private HelpScoutHttpTransport $transport,
    ) {}

    /**
     * @return list<DomainConversation>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    #[Override]
    public function getConversations(ConversationQueryParams $params): array
    {
        $firstPage = $this->transport->get(self::ENDPOINT, $this->buildApiParams($params));

        return \array_merge(...$this->completeLists([$params], [$firstPage]));
    }

    /**
     * @return list<DomainConversation>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    #[Override]
    public function findMatches(ConversationQueryParams $params): array
    {
        return $this->parseConversations(
            $this->transport->getOnceRedacted(self::ENDPOINT, $this->buildApiParams($params), self::LOOKUP_TIMEOUT_SECONDS),
        );
    }

    /**
     * @param list<ConversationQueryParams> $queries
     *
     * @return list<list<DomainConversation>>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    #[Override]
    public function getConversationsBatch(array $queries): array
    {
        if ($queries === []) {
            return [];
        }

        if (\count($queries) === 1) {
            return [$this->getConversations($queries[0])];
        }

        $firstPages = $this->transport->poolGet($this->buildKeyedRequestParams($queries));
        \ksort($firstPages);

        return $this->completeLists($queries, \array_values($firstPages));
    }

    /**
     * @param list<ConversationQueryParams> $queries
     *
     * @return array<string, array<string, mixed>>
     */
    private function buildKeyedRequestParams(array $queries): array
    {
        $requests = [];

        foreach ($queries as $index => $query) {
            $requests[(string) $index] = $this->buildApiParams($query);
        }

        /** @var array<string, array<string, mixed>> */
        return $requests;
    }

    /**
     * @param list<ConversationQueryParams> $queries
     * @param list<Response> $firstPages one per query, in query order
     *
     * @return list<list<DomainConversation>>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    private function completeLists(array $queries, array $firstPages): array
    {
        $laterRequests = \array_map($this->buildLaterPageRequests(...), \array_keys($queries), $queries, $firstPages);
        $laterPages = $this->transport->poolGet(\array_merge(...$laterRequests));
        // intentional: the pool returns responses in the order they finish.
        \ksort($laterPages, \SORT_NATURAL);

        return \array_map(
            fn(Response $firstPage, array $requests): array => $this->mergePages([
                $firstPage,
                ...\array_values(\array_intersect_key($laterPages, $requests)),
            ]),
            $firstPages,
            $laterRequests,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     *
     * @throws InvalidApiResponseException
     */
    private function buildLaterPageRequests(int $index, ConversationQueryParams $query, Response $firstPage): array
    {
        $page = HelpScoutResponseParser::parsePage($firstPage);

        if ($page->totalPages > self::MAX_PAGES_PER_QUERY) {
            Log::warning('HelpScout conversation list cut at the page cap', [
                'query' => $query->queryName,
                'agent_id' => $query->agentId,
                'mailbox_id' => $query->mailboxId,
                'total' => $page->totalElements,
                'max_pages' => self::MAX_PAGES_PER_QUERY,
            ]);
        }

        $requests = [];
        $lastPage = \min($page->totalPages, self::MAX_PAGES_PER_QUERY);

        for ($number = 2; $number <= $lastPage; $number++) {
            $requests["query-{$index}-page-{$number}"] = [...$this->buildApiParams($query), 'page' => $number];
        }

        return $requests;
    }

    /**
     * @param list<Response> $pages
     *
     * @return list<DomainConversation>
     *
     * @throws InvalidApiResponseException
     */
    private function mergePages(array $pages): array
    {
        $conversationsById = [];

        foreach ($pages as $page) {
            foreach ($this->parseConversations($page) as $conversation) {
                $conversationsById[$conversation->id] ??= $conversation;
            }
        }

        return \array_values($conversationsById);
    }

    /**
     * @return list<DomainConversation>
     *
     * @throws InvalidApiResponseException
     */
    private function parseConversations(Response $response): array
    {
        /** @var list<DomainConversation> */
        return HelpScoutResponseParser::parseEmbeddedCollectionToDomain(
            $response,
            'conversations',
            ConversationResponse::class,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildApiParams(ConversationQueryParams $params): array
    {
        return \array_filter([
            'assigned_to' => $params->agentId,
            'status' => $params->status,
            'tag' => $params->tag,
            'mailbox' => $params->mailboxId,
            'query' => $params->query,
            'sortField' => $params->sortField?->value,
            'sortOrder' => $params->sortOrder?->value,
        ], static fn(mixed $v): bool => $v !== null);
    }
}
