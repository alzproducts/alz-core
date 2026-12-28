<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\Support\ApiRetryStrategy;
use Closure;
use Exception;
use GuzzleHttp\Promise\PromiseInterface;
use HelpScout\Api\ApiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final readonly class HelpScoutHttpTransport
{
    private const string SERVICE_NAME = 'HelpScout';

    public function __construct(
        private HelpScoutConfig $config,
        private ApiClient $sdkClient,
        private HttpFactory $httpFactory,
        private HelpScoutErrorHandler $errorHandler,
    ) {}

    /**
     * @param array<string, mixed> $queryParams
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function get(string $endpoint, array $queryParams = []): Response
    {
        return $this->executeWithAuthRetry(
            fn(): Response => $this->createRequest()
                ->send('GET', HelpScoutConfig::BASE_URL . $endpoint, ['query' => $queryParams])
                ->throw(),
        );
    }

    /**
     * @param array<string, mixed> $queryParams
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function getOnceRedacted(string $endpoint, array $queryParams, int $timeoutSeconds): Response
    {
        try {
            /** @var array<string, string> $authHeaders */
            $authHeaders = $this->sdkClient->getAuthenticator()->getAuthHeader();

            $response = $this->httpFactory->withHeaders($authHeaders)
                ->timeout($timeoutSeconds)
                ->send('GET', HelpScoutConfig::BASE_URL . $endpoint, ['query' => $queryParams]);
        } catch (Exception $e) {
            throw $this->errorHandler->handleRedactedException($e);
        }

        if ($response->failed()) {
            throw $this->errorHandler->handleRedactedResponse($response);
        }

        return $response;
    }

    /**
     * @param array<string, array<string, mixed>> $requests
     *
     * @return array<string, Response>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function poolGet(array $requests): array
    {
        if ($requests === []) {
            return [];
        }

        $poolResults = $this->sendPool($requests);

        if ($this->poolHasAuthFailure($poolResults)) {
            $this->refreshAuthToken();
            $poolResults = $this->sendPool($requests);
        }

        return $this->processPoolResults($poolResults);
    }

    /**
     * @param array<string, array<string, mixed>> $requests
     *
     * @return array<string, Response|Throwable>
     */
    private function sendPool(array $requests): array
    {
        /** @var array<string, string> $authHeaders */
        $authHeaders = $this->sdkClient->getAuthenticator()->getAuthHeader();

        /** @var array<string, Response|Throwable> */
        return $this->httpFactory->pool(fn(Pool $pool): array => $this->buildPoolGetRequests($pool, $requests, $authHeaders));
    }

    /**
     * In Http::pool an HTTP 401 arrives as a failed Response, not a thrown
     * exception — only connection-level failures arrive as Throwable.
     *
     * @param array<string, Response|Throwable> $poolResults
     */
    private function poolHasAuthFailure(array $poolResults): bool
    {
        return \array_any(
            $poolResults,
            static fn(Response|Throwable $result): bool => $result instanceof Response && $result->status() === 401,
        );
    }

    /**
     * @param array<string, array<string, mixed>> $requests
     * @param array<string, string> $authHeaders
     *
     * @return array<string, PromiseInterface|Response>
     */
    private function buildPoolGetRequests(Pool $pool, array $requests, array $authHeaders): array
    {
        $poolRequests = [];

        foreach ($requests as $key => $queryParams) {
            /** @phpstan-ignore cast.useless (PHP coerces numeric string keys to int at runtime) */
            $stringKey = (string) $key;
            $poolRequests[$stringKey] = $pool
                ->as($stringKey)
                ->withHeaders($authHeaders)
                ->retry(
                    times: $this->config->retryAttempts,
                    sleepMilliseconds: 100,
                    when: ApiRetryStrategy::answeredErrorsOnly(),
                    throw: false,
                )
                ->timeout($this->config->timeoutSeconds)
                ->get(HelpScoutConfig::BASE_URL . '/conversations', $queryParams);
        }

        return $poolRequests;
    }

    /**
     * @param array<string, Response|Throwable> $poolResults
     *
     * @return array<string, Response>
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function processPoolResults(array $poolResults): array
    {
        /** @var array<string, Response> $responses */
        $responses = [];

        foreach ($poolResults as $key => $result) {
            /** @phpstan-ignore cast.useless (PHP coerces numeric string keys to int at runtime) */
            $stringKey = (string) $key;
            $responses[$stringKey] = $this->handlePoolGetResult($stringKey, $result);
        }

        return $responses;
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function handlePoolGetResult(string $key, Response|Throwable $result): Response
    {
        if ($result instanceof Throwable) {
            $this->handleThrowableResult($key, $result);
        }

        if ($result->failed()) {
            try {
                $result->throw();
            } catch (RequestException $e) {
                throw $this->errorHandler->handleRequestException($e);
            }
        }

        return $result;
    }

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function handleThrowableResult(string $key, Throwable $throwable): never
    {
        Log::error(self::SERVICE_NAME . ' API pool request failed', [
            'key' => $key,
            'error' => $throwable->getMessage(),
            'exception_class' => $throwable::class,
        ]);

        if ($throwable instanceof ConnectionException) {
            throw $this->errorHandler->handleConnectionException($throwable);
        }

        if ($throwable instanceof RequestException) {
            throw $this->errorHandler->handleRequestException($throwable);
        }

        throw new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $throwable);
    }

    /**
     * The SDK hands out a cached bearer token without an expiry check, so an expired
     * token yields a 401.
     *
     * @param-immediately-invoked-callable $request
     *
     * @param Closure(): Response $request
     *
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function executeWithAuthRetry(Closure $request): Response
    {
        try {
            return $request();
        } catch (RequestException $e) {
            if ($e->response->status() === 401) {
                $this->refreshAuthToken();

                try {
                    return $request();
                } catch (RequestException $retryException) {
                    throw $this->errorHandler->handleRequestException($retryException);
                } catch (ConnectionException $retryException) {
                    throw $this->errorHandler->handleConnectionException($retryException);
                } catch (Exception $retryException) {
                    throw $this->errorHandler->handleUnexpectedException($retryException);
                }
            }

            throw $this->errorHandler->handleRequestException($e);
        } catch (ConnectionException $e) {
            throw $this->errorHandler->handleConnectionException($e);
        } catch (Exception $e) {
            throw $this->errorHandler->handleUnexpectedException($e);
        }
    }

    /**
     * The call mutates the SDK's in-memory singleton authenticator, so the next
     * getAuthHeader() returns the fresh token.
     *
     * @throws AuthenticationExpiredException
     */
    private function refreshAuthToken(): void
    {
        try {
            $this->sdkClient->getAuthenticator()->fetchAccessAndRefreshToken();
        } catch (Throwable $e) {
            Log::error(self::SERVICE_NAME . ' API token refresh failed', [
                'error' => $e->getMessage(),
                'exception_class' => $e::class,
            ]);

            throw new AuthenticationExpiredException(self::SERVICE_NAME, 'Token refresh failed', $e);
        }
    }

    /**
     * @throws RuntimeException
     */
    private function createRequest(): PendingRequest
    {
        /** @var array<string, string> $authHeaders */
        $authHeaders = $this->sdkClient->getAuthenticator()->getAuthHeader();

        return $this->httpFactory->withHeaders($authHeaders)
            ->retry(
                times: $this->config->retryAttempts,
                sleepMilliseconds: 100,
                when: ApiRetryStrategy::defaultRetry(),
            )
            ->timeout($this->config->timeoutSeconds);
    }
}
