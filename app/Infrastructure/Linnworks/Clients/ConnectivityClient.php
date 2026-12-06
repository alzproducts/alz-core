<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\Linnworks\ConnectivityClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Linnworks\LinnworksSessionManager;
use DateMalformedStringException;
use Illuminate\Support\Facades\Log;

final readonly class ConnectivityClient implements ConnectivityClientInterface
{
    public function __construct(
        private LinnworksSessionManager $sessionManager,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function verifyConnectivity(): void
    {
        try {
            $this->sessionManager->getSession();
        } catch (DateMalformedStringException $e) {
            Log::critical('Linnworks session contains malformed date', [
                'error' => $e->getMessage(),
            ]);

            throw new InvalidApiResponseException(
                'Linnworks',
                'Session response contains malformed date: ' . $e->getMessage(),
                $e,
            );
        }
    }
}
