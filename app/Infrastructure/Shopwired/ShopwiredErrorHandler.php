<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Support\ApiBodyRedactor;
use App\Infrastructure\Support\RetryAfterParser;
use App\Infrastructure\Support\TransientLogThrottle;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

final readonly class ShopwiredErrorHandler
{
    private const string SERVICE_NAME = 'Shopwired';

    private const string SERVICE_KEY = 'shopwired';

    public function __construct(
        private TransientLogThrottle $logThrottle,
        private ApiBodyRedactor $redactor = new ApiBodyRedactor(ShopwiredConfig::PERSONAL_FIELDS),
    ) {}

    /**
     * @param array<array-key, mixed> $sent
     */
    public function handleRequestException(
        RequestException $e,
        string $endpoint,
        array $sent,
    ): InvalidApiRequestException|AuthenticationExpiredException|ResourceNotAvailableException|ExternalServiceUnavailableException {
        return match ($e->response->status()) {
            400, 414, 422 => $this->handleBadRequest($e, $endpoint, $sent),
            401, 403 => self::handleAuthenticationFailure($e),
            404 => self::handleNotFound($e, $endpoint),
            429 => self::handleRateLimit($e),
            default => $this->handleServerError($e),
        };
    }

    /**
     * @param array<array-key, mixed> $sent
     */
    private function handleBadRequest(RequestException $e, string $endpoint, array $sent): InvalidApiRequestException
    {
        $message = $e->response->json('message');

        Log::error(self::SERVICE_NAME . ' API invalid request', [
            'status' => $e->response->status(),
            'endpoint' => $endpoint,
            'error' => $e->getMessage(),
            'response_message' => \is_string($message) ? $message : 'No message provided',
            'request_body' => $this->redactor->redactData($sent),
        ]);

        return new InvalidApiRequestException(
            self::SERVICE_NAME,
            \is_string($message) ? $message : 'Invalid request parameters',
            $e,
        );
    }

    private static function handleAuthenticationFailure(RequestException $e): AuthenticationExpiredException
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

    private static function handleNotFound(RequestException $e, string $endpoint): ResourceNotAvailableException
    {
        Log::warning(self::SERVICE_NAME . ' API returned 404, treating as transient (possible consistency lag)', [
            'endpoint' => $endpoint,
            'error' => $e->getMessage(),
        ]);

        return new ResourceNotAvailableException(self::SERVICE_NAME, $endpoint, 'unknown', retryAfter: 30, previous: $e);
    }

    private static function handleRateLimit(RequestException $e): ExternalServiceUnavailableException
    {
        $retryAfter = RetryAfterParser::parse($e->response->header('Retry-After'));

        Log::warning(self::SERVICE_NAME . ' API rate limited', [
            'retry_after' => $retryAfter,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, $retryAfter, $e);
    }

    public function handleServerError(RequestException $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API request failed', [
            'status' => $e->response->status(),
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    public function handleConnectionException(ConnectionException $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API connection failed', [
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    public function handleUnexpectedException(Exception $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API unexpected error', [
            'exception' => $e::class,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

}
