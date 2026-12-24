<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Support\ApiRetryStrategy;
use Closure;
use DateMalformedStringException;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;
use RuntimeException;

final readonly class LinnworksHttpTransport implements LinnworksTransportInterface
{
    private const string SERVICE_NAME = 'Linnworks';

    public function __construct(
        private LinnworksConfig $config,
        private LinnworksSessionManager $sessionManager,
        private LinnworksErrorHandler $errorHandler,
    ) {}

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
    public function get(string $endpoint, array $query = []): Response
    {
        return $this->executeWithAuthRetry(
            // @phpstan-ignore missingType.checkedException, missingType.checkedException (closure exceptions caught in executeWithAuthRetry)
            fn(LinnworksSession $session): Response => $this->createBaseRequest($session, $endpoint)
                ->send('GET', $endpoint, ['query' => $query])
                ->throw(),
            $endpoint,
            $query,
        );
    }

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
    public function post(string $endpoint, array $data = [], bool $urgent = false): Response
    {
        try {
            $formData = $data === [] ? [] : ['request' => \json_encode($data, \JSON_THROW_ON_ERROR)];
        } catch (JsonException $e) {
            Log::error(self::SERVICE_NAME . ' failed to serialize request data', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage(),
            ]);

            throw new InvalidApiRequestException(
                self::SERVICE_NAME,
                'Request data could not be serialized: ' . $e->getMessage(),
                $e,
            );
        }

        return $this->executeWithAuthRetry(
            // @phpstan-ignore missingType.checkedException, missingType.checkedException (closure exceptions caught in executeWithAuthRetry)
            fn(LinnworksSession $session): Response => $this->createBaseRequest($session, $endpoint, $urgent)
                ->send('POST', $endpoint, ['form_params' => $formData])
                ->throw(),
            $endpoint,
            $formData,
        );
    }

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
    public function postJson(string $endpoint, array $data = []): Response
    {
        return $this->executeWithAuthRetry(
            // @phpstan-ignore missingType.checkedException, missingType.checkedException (closure exceptions caught in executeWithAuthRetry)
            fn(LinnworksSession $session): Response => $this->createBaseRequest($session, $endpoint)
                ->asJson()
                ->post($endpoint, $data)
                ->throw(),
            $endpoint,
            $data,
        );
    }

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
    public function postFormParams(string $endpoint, array $params = [], bool $urgent = false): Response
    {
        $formParams = LinnworksParamConverter::convertToFormParams($params, $endpoint);

        return $this->executeWithAuthRetry(
            // @phpstan-ignore missingType.checkedException, missingType.checkedException (closure exceptions caught in executeWithAuthRetry)
            fn(LinnworksSession $session): Response => $this->createBaseRequest($session, $endpoint, $urgent)
                ->asForm()
                ->post($endpoint, $formParams)
                ->throw(),
            $endpoint,
            $formParams,
        );
    }

    /**
     * @param-immediately-invoked-callable $request
     * @param Closure(LinnworksSession): Response $request
     * @param array<array-key, mixed> $sent
     *
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    private function executeWithAuthRetry(Closure $request, string $endpoint, array $sent): Response
    {
        $session = $this->fetchSession();

        try {
            return $request($session);
        } catch (RequestException $e) {
            if ($e->response->status() === 401) {
                $this->sessionManager->invalidate();
                $session = $this->fetchSession();

                try {
                    return $request($session);
                } catch (RequestException $retryException) {
                    throw $this->errorHandler->handleRequestException($retryException, $endpoint, $sent);
                } catch (ConnectionException $retryException) {
                    throw $this->errorHandler->handleConnectionException($retryException);
                } catch (Exception $retryException) {
                    throw $this->errorHandler->handleUnexpectedException($retryException);
                }
            }

            throw $this->errorHandler->handleRequestException($e, $endpoint, $sent);
        } catch (ConnectionException $e) {
            throw $this->errorHandler->handleConnectionException($e);
        } catch (Exception $e) {
            throw $this->errorHandler->handleUnexpectedException($e);
        }
    }

    /**
     * @throws InvalidApiResponseException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    private function fetchSession(): LinnworksSession
    {
        try {
            return $this->sessionManager->getSession();
        } catch (DateMalformedStringException $e) {
            Log::critical(self::SERVICE_NAME . ' session contains malformed date', [
                'error' => $e->getMessage(),
            ]);

            throw new InvalidApiResponseException(
                self::SERVICE_NAME,
                'Session response contains malformed date: ' . $e->getMessage(),
                $e,
            );
        }
    }

    /**
     * @throws RuntimeException
     */
    private function createBaseRequest(LinnworksSession $session, string $endpoint, bool $urgent = false): PendingRequest
    {
        /** @psalm-suppress TaintedSSRF Linnworks names each session's API server in its auth response, so the host comes from Linnworks, never from a request to us. */
        $request = Http::baseUrl(self::resolveBaseUrl($session->serverUrl, $endpoint))
            ->withHeaders(['Authorization' => $session->token])
            ->timeout($this->config->timeout);

        return $urgent
            ? $request->retry(2, 1000, ApiRetryStrategy::answeredErrorsOnly(), throw: false)
            : $request->retry(3, 1000, ApiRetryStrategy::defaultRetry(), throw: false);
    }

    private static function resolveBaseUrl(string $serverUrl, string $endpoint): string
    {
        if (\str_starts_with($endpoint, '/v2/')) {
            return (string) \preg_replace('#://[^.]+\.#', '://eu-api.', $serverUrl);
        }

        return $serverUrl;
    }
}
