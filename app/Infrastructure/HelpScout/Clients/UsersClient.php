<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Clients;

use App\Application\Contracts\HelpScout\AgentsClientInterface;
use App\Domain\CustomerService\ValueObjects\SupportAgent;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\HelpScout\HelpScoutHttpTransport;
use App\Infrastructure\HelpScout\HelpScoutResponseParser;
use App\Infrastructure\HelpScout\Responses\UserResponse;

final readonly class UsersClient implements AgentsClientInterface
{
    private const string ENDPOINT = '/users';

    public function __construct(
        private HelpScoutHttpTransport $transport,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function findByEmail(string $email): ?SupportAgent
    {
        /** @var SupportAgent|null */
        return HelpScoutResponseParser::findDomainInEmbeddedCollection(
            $this->transport->get(self::ENDPOINT),
            'users',
            UserResponse::class,
            static fn(UserResponse $user): bool => $user->matchesEmail($email),
        );
    }

    /**
     * @return list<SupportAgent>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function list(): array
    {
        /** @var list<SupportAgent> */
        return HelpScoutResponseParser::parseEmbeddedCollectionToDomain(
            $this->transport->get(self::ENDPOINT),
            'users',
            UserResponse::class,
        );
    }
}
