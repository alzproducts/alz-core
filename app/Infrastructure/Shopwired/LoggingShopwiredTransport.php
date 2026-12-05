<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Infrastructure\Shopwired\Enums\ShopwiredLogLevel;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use JsonException;

final readonly class LoggingShopwiredTransport implements ShopwiredTransportInterface
{
    private const string SERVICE_NAME = 'Shopwired';
    private const int MAX_BODY_LENGTH = 1000;

    public function __construct(
        private ShopwiredTransportInterface $inner,
        private ShopwiredLogLevel $logLevel,
    ) {}

    /**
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
    ): Response {
        $this->logRequest('GET', $endpoint, $query);
        $start = \microtime(true);

        $response = $this->inner->get($endpoint, $query, $retry, $strategy);

        $this->logResponse($endpoint, $response, \microtime(true) - $start);

        return $response;
    }

    /**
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
    ): Response {
        $this->logRequest('POST', $endpoint, $data);
        $start = \microtime(true);

        $response = $this->inner->post($endpoint, $data, $retry, $strategy);

        $this->logResponse($endpoint, $response, \microtime(true) - $start);

        return $response;
    }

    /**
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
    ): Response {
        $this->logRequest('PUT', $endpoint, $data);
        $start = \microtime(true);

        $response = $this->inner->put($endpoint, $data, $retry, $strategy);

        $this->logResponse($endpoint, $response, \microtime(true) - $start);

        return $response;
    }

    /**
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
    ): Response {
        return $this->inner->getResource($resourceType, $id, $endpoint, $query);
    }

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function poolPost(array $requests): PoolPostResult
    {
        $this->logPoolRequest($requests);
        $start = \microtime(true);

        $result = $this->inner->poolPost($requests);

        $this->logPoolResponse($result->responses, \microtime(true) - $start);

        return $result;
    }

    /**
     * @param array<mixed> $data
     */
    private function logRequest(string $method, string $endpoint, array $data): void
    {
        $context = ['method' => $method, 'endpoint' => $endpoint];

        if ($this->logLevel === ShopwiredLogLevel::Debug && $data !== []) {
            $context['body'] = self::truncate(self::safeJsonEncode($data));
        }

        Log::debug(self::SERVICE_NAME . ' API request', $context);
    }

    private function logResponse(string $endpoint, Response $response, float $duration): void
    {
        $context = [
            'endpoint' => $endpoint,
            'status' => $response->status(),
            'duration_ms' => \round($duration * 1000, 2),
        ];

        if ($this->logLevel === ShopwiredLogLevel::Debug) {
            $context['body'] = self::truncate($response->body());
        }

        Log::debug(self::SERVICE_NAME . ' API response', $context);
    }

    /**
     * @param array<string, array{endpoint: string, data: array<string, mixed>}> $requests
     */
    private function logPoolRequest(array $requests): void
    {
        $endpoints = \array_map(
            static fn(array $r): string => $r['endpoint'],
            $requests,
        );

        $context = [
            'method' => 'POOL_POST',
            'request_count' => \count($requests),
            'endpoints' => $endpoints,
        ];

        if ($this->logLevel === ShopwiredLogLevel::Debug) {
            $context['bodies'] = \array_map(
                static fn(array $r): string => self::truncate(self::safeJsonEncode($r['data'])),
                $requests,
            );
        }

        Log::debug(self::SERVICE_NAME . ' API pool request', $context);
    }

    /**
     * @param array<string, Response> $responses
     */
    private function logPoolResponse(array $responses, float $duration): void
    {
        $context = [
            'response_count' => \count($responses),
            'duration_ms' => \round($duration * 1000, 2),
        ];

        if ($this->logLevel === ShopwiredLogLevel::Debug) {
            $context['bodies'] = \array_map(
                static fn(Response $r): string => self::truncate($r->body()),
                $responses,
            );
        }

        Log::debug(self::SERVICE_NAME . ' API pool response', $context);
    }

    private static function truncate(string $body): string
    {
        return \mb_strlen($body) <= self::MAX_BODY_LENGTH
            ? $body
            : \mb_substr($body, 0, self::MAX_BODY_LENGTH) . '...(truncated)';
    }

    /**
     * @param array<mixed> $data
     */
    private static function safeJsonEncode(array $data): string
    {
        try {
            return \json_encode($data, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return '[unserializable data]';
        }
    }
}
