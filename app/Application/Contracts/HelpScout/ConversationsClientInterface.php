<?php

declare(strict_types=1);

namespace App\Application\Contracts\HelpScout;

use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface ConversationsClientInterface
{
    /**
     * @return list<Conversation>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getConversations(ConversationQueryParams $params): array;

    /**
     * @param list<ConversationQueryParams> $queries
     *
     * @return list<list<Conversation>>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getConversationsBatch(array $queries): array;
}
