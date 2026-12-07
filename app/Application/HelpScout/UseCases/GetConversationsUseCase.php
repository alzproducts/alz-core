<?php

declare(strict_types=1);

namespace App\Application\HelpScout\UseCases;

use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Application\HelpScout\Services\CachingHelpScoutService;
use App\Application\HelpScout\Support\ConversationSorter;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use Psr\Log\LoggerInterface;

final readonly class GetConversationsUseCase
{
    public function __construct(
        private CachingHelpScoutService $service,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<Conversation>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    public function execute(ConversationQueryParams $params, bool $forceRefresh = false): array
    {
        $this->logger->info('Getting HelpScout conversations', [
            'query_name' => $params->queryName,
            'force_refresh' => $forceRefresh,
        ]);

        if ($forceRefresh) {
            $this->service->invalidateConversations($params);
        }

        $conversations = $this->service->getConversations($params);

        return ConversationSorter::byStatusAndDate($conversations);
    }
}
