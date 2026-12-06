<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Customer\ValueObjects\Customer;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use Generator;

interface CustomerClientInterface
{
    /**
     * @return Generator<int, list<Customer>, mixed, void>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function iterateCustomerBatches(
        ?int $maxTradePages = null,
        ?int $maxNonTradePages = null,
    ): Generator;

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function getCustomerById(int $id): Customer;

    /**
     * ShopWired allows one email on several accounts (e.g. trade and non-trade); this returns whichever match
     * ShopWired lists first; use getCustomerById() when the exact account matters.
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function searchByEmail(string $email): ?Customer;
}
