<?php

declare(strict_types=1);

namespace App\Application\HelpScout\UseCases;

use App\Application\Contracts\EscalationsConfigRepositoryInterface;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Application\HelpScout\Services\CachingHelpScoutService;
use App\Application\HelpScout\Support\ConversationSorter;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\CustomerService\ValueObjects\EscalationsConfig;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\ConfigurationNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class GetEscalationsUseCase
{
    public function __construct(
        private CachingHelpScoutService $helpScout,
        private EscalationsConfigRepositoryInterface $escalationsConfig,
        private int $supportMailboxId,
        private int $purchaseOrdersMailboxId,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<Conversation>
     *
     * @throws ConfigurationNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws MalformedStoredDataException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    public function execute(bool $forceRefresh = false): array
    {
        $this->logger->info('Getting HelpScout escalations', ['force_refresh' => $forceRefresh]);

        $config = $this->escalationsConfig->get();
        $queries = $this->buildQueries($config);

        if ($forceRefresh) {
            foreach ($queries as $params) {
                $this->helpScout->invalidateConversations($params);
            }
        }

        return $this->executeAndProcess($queries, $config);
    }

    /**
     * @return list<ConversationQueryParams>
     */
    private function buildQueries(EscalationsConfig $config): array
    {
        $priorityTags = \array_values($config->priorityTags);
        $excludedTags = \array_values($config->excludedTags);

        return [
            ...$this->buildMailboxQueries($this->supportMailboxId, $config, $priorityTags, $excludedTags),
            ...$this->buildMailboxQueries($this->purchaseOrdersMailboxId, $config, $priorityTags, $excludedTags),
            ConversationQueryParams::manuallyAssigned($config->assignedTag),
        ];
    }

    /**
     * @param list<string> $priorityTags
     * @param list<string> $excludedTags
     *
     * @return array{ConversationQueryParams, ConversationQueryParams}
     */
    private function buildMailboxQueries(
        int $mailboxId,
        EscalationsConfig $config,
        array $priorityTags,
        array $excludedTags,
    ): array {
        return [
            ConversationQueryParams::latePriority(
                mailboxId: $mailboxId,
                priorityTags: $priorityTags,
                excludedTags: $excludedTags,
                thresholdHours: $config->latePriorityThresholdHours,
            ),
            ConversationQueryParams::lateStandard(
                mailboxId: $mailboxId,
                excludedTags: $excludedTags,
                thresholdHours: $config->lateThresholdHours,
            ),
        ];
    }

    /**
     * @param list<ConversationQueryParams> $queries
     *
     * @return list<Conversation>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    private function executeAndProcess(array $queries, EscalationsConfig $config): array
    {
        $conversations = $this->helpScout->getConversationsBatch($queries);
        $deduplicated = self::deduplicate($conversations);

        return ConversationSorter::byPriorityHierarchy($deduplicated, $config);
    }

    /**
     * @param list<Conversation> $conversations
     *
     * @return list<Conversation>
     */
    private static function deduplicate(array $conversations): array
    {
        $unique = [];

        foreach ($conversations as $conversation) {
            $unique[$conversation->id] ??= $conversation;
        }

        return \array_values($unique);
    }
}
