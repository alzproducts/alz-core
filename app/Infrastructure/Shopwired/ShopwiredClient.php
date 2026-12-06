<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Application\Contracts\Shopwired\ConnectivityClientInterface;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;

final readonly class ShopwiredClient implements ConnectivityClientInterface
{
    private const string ENDPOINT_BUSINESS = 'business';

    public function __construct(
        private ShopwiredTransportInterface $transport,
    ) {}

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function verifyConnectivity(): void
    {
        $this->transport->get(self::ENDPOINT_BUSINESS, retry: false);
    }

}
