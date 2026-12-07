<?php

declare(strict_types=1);

namespace App\Application\HelpScout\Support;

use App\Application\Contracts\HelpScout\MailboxesClientInterface;
use App\Application\Contracts\ResilientCacheInterface;
use App\Application\Support\CacheTimesTrait;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

final readonly class MailboxEnrichmentService
{
    use CacheTimesTrait;

    private const string CACHE_KEY = 'helpscout:mailboxes';

    public function __construct(
        private MailboxesClientInterface $mailboxesClient,
        private ResilientCacheInterface $cache,
    ) {}

    /**
     * @param list<Conversation> $conversations
     *
     * @return list<Conversation>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    public function enrich(array $conversations): array
    {
        if ($conversations === []) {
            return [];
        }

        $nameMap = $this->getMailboxNameMap();

        return \array_map(
            static fn(Conversation $c): Conversation => $c->withMailboxName($nameMap[$c->mailboxId] ?? null),
            $conversations,
        );
    }

    /**
     * @return array<int, string>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    private function getMailboxNameMap(): array
    {
        $mailboxes = $this->cache->remember(
            self::CACHE_KEY,
            self::SEVEN_DAYS,
            fn(): array => $this->mailboxesClient->list(),
        );

        $nameMap = [];
        foreach ($mailboxes as $mailbox) {
            $nameMap[$mailbox->id] = $mailbox->name;
        }

        return $nameMap;
    }
}
