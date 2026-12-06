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
use Override;

final readonly class ConversationsClient implements ConversationsClientInterface, ContactConversationLookupInterface
{
    private const string ENDPOINT = '/conversations';

    private const int LOOKUP_TIMEOUT_SECONDS = 10;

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
        /** @var list<DomainConversation> */
        return HelpScoutResponseParser::parseEmbeddedCollectionToDomain(
            $this->transport->get(self::ENDPOINT, $this->buildApiParams($params)),
            'conversations',
            ConversationResponse::class,
        );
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
        /** @var list<DomainConversation> */
        return HelpScoutResponseParser::parseEmbeddedCollectionToDomain(
            $this->transport->getSingleAttempt(self::ENDPOINT, $this->buildApiParams($params), self::LOOKUP_TIMEOUT_SECONDS),
            'conversations',
            ConversationResponse::class,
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

        $responses = $this->transport->poolGet($this->buildKeyedRequestParams($queries));

        return $this->parsePoolResponses($responses);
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
     * @param array<string, Response> $responses
     *
     * @return list<list<DomainConversation>>
     *
     * @throws InvalidApiResponseException
     */
    private function parsePoolResponses(array $responses): array
    {
        $results = [];

        foreach ($responses as $index => $response) {
            /** @var list<DomainConversation> $conversations */
            $conversations = HelpScoutResponseParser::parseEmbeddedCollectionToDomain(
                $response,
                'conversations',
                ConversationResponse::class,
            );
            $results[(int) $index] = $conversations;
        }

        \ksort($results);

        return \array_values($results);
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
