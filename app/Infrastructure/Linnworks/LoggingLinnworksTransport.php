<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Enums\LinnworksLogLevel;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use JsonException;

final readonly class LoggingLinnworksTransport implements LinnworksTransportInterface
{
    private const string SERVICE_NAME = 'Linnworks';
    private const int MAX_BODY_LENGTH = 1000;

    public function __construct(
        private LinnworksTransportInterface $inner,
        private LinnworksLogLevel $logLevel,
    ) {}

    /**
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function get(string $endpoint, array $query = []): Response
    {
        $this->logRequest('GET', $endpoint, $query);
        $start = \microtime(true);

        $response = $this->inner->get($endpoint, $query);

        $this->logResponse($endpoint, $response, \microtime(true) - $start);

        return $response;
    }

    /**
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function post(string $endpoint, array $data = [], bool $urgent = false): Response
    {
        $this->logRequest('POST', $endpoint, $data);
        $start = \microtime(true);

        $response = $this->inner->post($endpoint, $data, $urgent);

        $this->logResponse($endpoint, $response, \microtime(true) - $start);

        return $response;
    }

    /**
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function postJson(string $endpoint, array $data = []): Response
    {
        $this->logRequest('POST_JSON', $endpoint, $data);
        $start = \microtime(true);

        $response = $this->inner->postJson($endpoint, $data);

        $this->logResponse($endpoint, $response, \microtime(true) - $start);

        return $response;
    }

    /**
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function postFormParams(string $endpoint, array $params = [], bool $urgent = false): Response
    {
        $this->logRequest('POST_FORM', $endpoint, $params);
        $start = \microtime(true);

        $response = $this->inner->postFormParams($endpoint, $params, $urgent);

        $this->logResponse($endpoint, $response, \microtime(true) - $start);

        return $response;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function logRequest(string $method, string $endpoint, array $data): void
    {
        $context = ['method' => $method, 'endpoint' => $endpoint];

        if ($this->logLevel === LinnworksLogLevel::Debug && $data !== []) {
            $context['body'] = $this->truncate(self::safeJsonEncode($data));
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

        if ($this->logLevel === LinnworksLogLevel::Debug) {
            $context['body'] = $this->truncate($response->body());
        }

        Log::debug(self::SERVICE_NAME . ' API response', $context);
    }

    private function truncate(string $body): string
    {
        return \mb_strlen($body) <= self::MAX_BODY_LENGTH
            ? $body
            : \mb_substr($body, 0, self::MAX_BODY_LENGTH) . '...(truncated)';
    }

    /**
     * @param array<string, mixed> $data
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
