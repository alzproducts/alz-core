<?php

declare(strict_types=1);

namespace App\Infrastructure\ReviewsIo;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Infrastructure\Support\ApiRetryStrategy;
use App\Infrastructure\Support\RetryAfterParser;
use App\Infrastructure\Support\TransientLogThrottle;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final readonly class ReviewsIoHttpTransport
{
    private const string SERVICE_NAME = 'Reviews.io';

    private const string SERVICE_KEY = 'reviewsio';

    public function __construct(
        private ReviewsIoConfig $config,
        private TransientLogThrottle $logThrottle,
    ) {}

    /**
     * @param array<string, mixed> $queryParams
     *
     * @throws InvalidApiRequestException When request parameters are invalid (400)
     * @throws AuthenticationExpiredException When credentials invalid/expired (401/403)
     * @throws ResourceNotFoundException When requested resource not found (404)
     * @throws ExternalServiceUnavailableException When API unavailable, rate limited, or connection fails
     */
    public function get(string $endpoint, array $queryParams = []): Response
    {
        try {
            return $this->createRequest()
                ->send('GET', $endpoint, ['query' => $queryParams])
                ->throw();
        } catch (RequestException $e) {
            throw $this->handleRequestException($e, $endpoint);
        } catch (ConnectionException $e) {
            throw $this->handleConnectionException($e);
        } catch (Exception $e) {
            // Laravel's retry() helper can rethrow any Exception from the HTTP callback
            throw $this->handleUnexpectedException($e);
        }
    }

    /**
     * @throws RuntimeException When HTTP factory cannot be resolved (container misconfiguration)
     */
    private function createRequest(): PendingRequest
    {
        return Http::baseUrl($this->config->baseUrl)
            ->withQueryParameters([
                'apikey' => $this->config->apiKey,
                'store' => $this->config->storeId,
            ])
            ->retry(
                times: $this->config->retryTimes,
                sleepMilliseconds: $this->config->retryDelay,
                when: ApiRetryStrategy::defaultRetry(),
            )
            ->timeout($this->config->timeout);
    }

    private function handleRequestException(
        RequestException $e,
        string $endpoint,
    ): InvalidApiRequestException|AuthenticationExpiredException|ResourceNotFoundException|ExternalServiceUnavailableException {
        return match ($e->response->status()) {
            400, 422 => $this->handleBadRequest($e),
            401, 403 => $this->handleAuthenticationFailure($e),
            404 => $this->handleNotFound($e, $endpoint),
            429 => $this->handleRateLimit($e),
            default => $this->handleServerError($e),
        };
    }

    private function handleBadRequest(RequestException $e): InvalidApiRequestException
    {
        $body = $e->response->json();

        Log::error(self::SERVICE_NAME . ' API invalid request', [
            'status' => $e->response->status(),
            'error' => $e->getMessage(),
            'response' => $body,
        ]);

        $message = \is_array($body) ? ($body['message'] ?? null) : null;

        return new InvalidApiRequestException(
            self::SERVICE_NAME,
            \is_string($message) ? $message : 'Invalid request parameters',
            $e,
        );
    }

    private function handleAuthenticationFailure(RequestException $e): AuthenticationExpiredException
    {
        $status = $e->response->status();

        Log::error(self::SERVICE_NAME . ' API authentication failed', [
            'status' => $status,
            'error' => $e->getMessage(),
        ]);

        return new AuthenticationExpiredException(
            self::SERVICE_NAME,
            $status === 401 ? 'Invalid credentials' : 'Insufficient permissions',
            $e,
        );
    }

    private function handleNotFound(RequestException $e, string $endpoint): ResourceNotFoundException
    {
        Log::warning(self::SERVICE_NAME . ' API resource not found', [
            'endpoint' => $endpoint,
            'error' => $e->getMessage(),
        ]);

        return ResourceNotFoundException::atEndpoint(self::SERVICE_NAME, $endpoint, $e);
    }

    private function handleRateLimit(RequestException $e): ExternalServiceUnavailableException
    {
        $retryAfter = RetryAfterParser::parse($e->response->header('Retry-After'));

        Log::warning(self::SERVICE_NAME . ' API rate limited', [
            'retry_after' => $retryAfter,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, $retryAfter, $e);
    }

    private function handleServerError(RequestException $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API request failed', [
            'status' => $e->response->status(),
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    private function handleConnectionException(ConnectionException $e): ExternalServiceUnavailableException
    {
        $error = $this->withoutApiKey($e->getMessage());

        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API connection failed', [
            'error' => $error,
        ]);

        // intentional: $e is not chained; it and its previous exceptions can hold the API key.
        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: new ConnectionException($error));
    }

    private function handleUnexpectedException(Exception $e): ExternalServiceUnavailableException
    {
        $error = $this->withoutApiKey($e->getMessage());

        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API unexpected error', [
            'exception' => $e::class,
            'error' => $error,
        ]);

        // intentional: $e is not chained; it and its previous exceptions can hold the API key.
        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: new RuntimeException($error));
    }

    /**
     * Transport errors quote the request URL, whose query string holds the API key.
     */
    private function withoutApiKey(string $message): string
    {
        $apiKey = $this->config->apiKey;

        return \str_replace([\rawurlencode($apiKey), \urlencode($apiKey), $apiKey], '[REDACTED]', $message);
    }
}
