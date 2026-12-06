<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Clients;

use App\Application\Contracts\HelpScout\MailboxesClientInterface;
use App\Domain\CustomerService\ValueObjects\Mailbox as DomainMailbox;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\HelpScout\HelpScoutHttpTransport;
use App\Infrastructure\HelpScout\HelpScoutResponseParser;
use App\Infrastructure\HelpScout\Responses\MailboxResponse;

final readonly class MailboxesClient implements MailboxesClientInterface
{
    private const string ENDPOINT = '/mailboxes';

    public function __construct(
        private HelpScoutHttpTransport $transport,
    ) {}

    /**
     * @return list<DomainMailbox>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function list(): array
    {
        /** @var list<DomainMailbox> */
        return HelpScoutResponseParser::parseEmbeddedCollectionToDomain(
            $this->transport->get(self::ENDPOINT),
            'mailboxes',
            MailboxResponse::class,
        );
    }
}
