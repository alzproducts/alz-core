<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Contracts;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use Illuminate\Http\Client\Response;

interface LinnworksTransportInterface
{
    /**
     * @param string $endpoint
     * @param array<string, mixed> $query
     *
     * @return Response
     *
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function get(string $endpoint, array $query = []): Response;

    /**
     * @param string $endpoint
     * @param array<string, mixed> $data
     *
     * @return Response
     *
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function post(string $endpoint, array $data = []): Response;

    /**
     * @param string $endpoint
     * @param array<string, mixed> $data
     *
     * @return Response
     *
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function postJson(string $endpoint, array $data = []): Response;

    /**
     * @param string $endpoint
     * @param array<string, scalar|array<mixed>|null> $params
     *
     * @return Response
     *
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function postFormParams(string $endpoint, array $params = []): Response;
}
