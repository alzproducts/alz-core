<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Contracts;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\PoolPostResult;
use App\Infrastructure\Shopwired\RetryStrategy;
use Illuminate\Http\Client\Response;

/**
 * @internal
 */
interface ShopwiredTransportInterface
{
    /**
     * @param array<string, mixed> $query
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function get(
        string $endpoint,
        array $query = [],
        bool $retry = true,
        RetryStrategy $strategy = RetryStrategy::Background,
    ): Response;

    /**
     * @param array<mixed> $data
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function post(
        string $endpoint,
        array $data = [],
        bool $retry = true,
        RetryStrategy $strategy = RetryStrategy::Background,
    ): Response;

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function put(
        string $endpoint,
        array $data = [],
        bool $retry = true,
        RetryStrategy $strategy = RetryStrategy::Background,
    ): Response;

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function delete(
        string $endpoint,
        bool $retry = true,
        RetryStrategy $strategy = RetryStrategy::Background,
    ): Response;

    /**
     * @param array<string, mixed> $query
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     */
    public function getResource(
        string $resourceType,
        int|string $id,
        string $endpoint,
        array $query = [],
    ): Response;

    /**
     * @param array<string, array{endpoint: string, data: array<string, mixed>}> $requests
     *
     * @throws ExternalServiceUnavailableException
     */
    public function poolPost(array $requests): PoolPostResult;
}
