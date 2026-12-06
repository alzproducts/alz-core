<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Clients;

use App\Application\Contracts\HelpScout\ConnectivityClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\HelpScout\HelpScoutHttpTransport;

final readonly class ConnectivityClient implements ConnectivityClientInterface
{
    public function __construct(
        private HelpScoutHttpTransport $transport,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     */
    public function verifyConnectivity(): void
    {
        $this->transport->get('/mailboxes');
    }
}
