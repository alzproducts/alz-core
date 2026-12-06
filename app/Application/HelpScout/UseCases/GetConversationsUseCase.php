<?php

declare(strict_types=1);

namespace App\Application\HelpScout\UseCases;

use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Application\HelpScout\Services\CachingHelpScoutService;
use App\Application\HelpScout\Support\ConversationSorter;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

final readonly class GetConversationsUseCase
{
    public function __construct(
        private CachingHelpScoutService $service,
    ) {}

    /**
     * @return list<Conversation>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function execute(ConversationQueryParams $params, bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            $this->service->invalidateConversations($params);
        }

        $conversations = $this->service->getConversations($params);

        return ConversationSorter::byStatusAndDate($conversations);
    }
}
