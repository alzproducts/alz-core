<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\Mixpanel\Contracts\MixpanelTransportInterface;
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

final readonly class MixpanelHttpTransport implements MixpanelTransportInterface
{
    private const string SERVICE_NAME = 'Mixpanel';

    private const string SERVICE_KEY = 'mixpanel';

    public function __construct(
        private MixpanelConfig $config,
        private TransientLogThrottle $logThrottle,
    ) {}

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function request(
        string $method,
        string $url,
        ?string $body = null,
        ?string $contentType = null,
        bool $retry = true,
    ): Response {
        try {
            $request = $this->createBaseRequest($retry);

            if (($body !== null) && ($contentType !== null)) {
                $request = $request->withBody($body, $contentType);
            }

            return $request
                ->send($method, $url)
                ->throw();
        } catch (RequestException $e) {
            throw $this->handleRequestException($e, $url);
        } catch (ConnectionException $e) {
            throw $this->handleConnectionException($e);
        } catch (Exception $e) {
            throw $this->handleUnexpectedException($e);
        }
    }

    /**
     * @throws RuntimeException
     */
    private function createBaseRequest(bool $retry): PendingRequest
    {
        $request = Http::withBasicAuth(
            $this->config->serviceAccountUsername,
            $this->config->serviceAccountPassword,
        )->timeout($this->config->timeoutSeconds);

        if ($retry) {
            $request = $request->retry(
                times: $this->config->retryTimes,
                sleepMilliseconds: $this->config->retryDelayMs,
                when: ApiRetryStrategy::defaultRetry(),
            );
        }

        return $request;
    }

    private function handleRequestException(
        RequestException $e,
        string $url,
    ): InvalidApiRequestException|AuthenticationExpiredException|ExternalServiceUnavailableException {
        return match ($e->response->status()) {
            400, 422 => $this->handleBadRequest($e),
            401, 403 => $this->handleAuthenticationFailure($e, $url),
            404 => $this->handleNotFound($e, $url),
            429 => $this->handleRateLimit($e),
            default => $this->handleServerError($e),
        };
    }

    private function handleBadRequest(RequestException $e): InvalidApiRequestException
    {
        $message = $e->response->json('error');

        Log::error(self::SERVICE_NAME . ' API invalid request', [
            'status' => $e->response->status(),
            'error' => $e->getMessage(),
            'response_message' => \is_string($message) ? $message : 'No message provided',
            'first_failure' => $e->response->json('failed_records.0.message'),
        ]);

        return new InvalidApiRequestException(
            self::SERVICE_NAME,
            \is_string($message) ? $message : 'Invalid request parameters',
            $e,
        );
    }

    private function handleAuthenticationFailure(RequestException $e, string $url): AuthenticationExpiredException
    {
        $status = $e->response->status();

        Log::error(self::SERVICE_NAME . ' API authentication failed', [
            'host' => \parse_url($url, PHP_URL_HOST),
            'path' => \parse_url($url, PHP_URL_PATH),
            'status' => $status,
            'error' => $e->getMessage(),
        ]);

        return new AuthenticationExpiredException(
            self::SERVICE_NAME,
            $status === 401 ? 'Invalid credentials' : 'Insufficient permissions',
            $e,
        );
    }

    private function handleNotFound(RequestException $e, string $url): InvalidApiRequestException
    {
        Log::error(self::SERVICE_NAME . ' API endpoint not found', [
            'url' => $url,
            'status' => 404,
            'error' => $e->getMessage(),
        ]);

        return new InvalidApiRequestException(
            self::SERVICE_NAME,
            "Endpoint not found: {$url}",
            $e,
        );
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
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API connection failed', [
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    private function handleUnexpectedException(Exception $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API unexpected error', [
            'exception' => $e::class,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

}
