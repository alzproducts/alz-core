<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\Support\RetryAfterParser;
use App\Infrastructure\Support\TransientLogThrottle;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

final readonly class HelpScoutErrorHandler
{
    private const string SERVICE_NAME = 'HelpScout';

    private const string SERVICE_KEY = 'helpscout';

    public function __construct(
        private TransientLogThrottle $logThrottle,
    ) {}

    public function handleRequestException(
        RequestException $e,
    ): InvalidApiRequestException|AuthenticationExpiredException|ExternalServiceUnavailableException {
        return match ($e->response->status()) {
            400, 422 => self::handleBadRequest($e),
            401, 403 => self::handleAuthenticationFailure($e),
            429 => self::handleRateLimit($e),
            default => $this->handleServerError($e),
        };
    }

    private static function handleBadRequest(RequestException $e): InvalidApiRequestException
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

    private static function handleAuthenticationFailure(RequestException $e): AuthenticationExpiredException
    {
        $status = $e->response->status();

        Log::error(self::SERVICE_NAME . ' API authentication failed', [
            'status' => $status,
            'error' => $e->getMessage(),
        ]);

        return new AuthenticationExpiredException(
            self::SERVICE_NAME,
            ($status === 401) ? 'Invalid credentials' : 'Insufficient permissions',
            $e,
        );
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

    public function handleRedactedResponse(
        Response $response,
    ): InvalidApiRequestException|AuthenticationExpiredException|ExternalServiceUnavailableException {
        $exception = self::redactedExceptionFor($response);
        $message = self::SERVICE_NAME . ' API redacted request failed';
        $context = ['status' => $response->status()];

        if ($exception instanceof ExternalServiceUnavailableException) {
            $this->logThrottle->logTransient(self::SERVICE_KEY, $message, $context);
        } else {
            Log::error($message, $context);
        }

        return $exception;
    }

    private static function redactedExceptionFor(
        Response $response,
    ): InvalidApiRequestException|AuthenticationExpiredException|ExternalServiceUnavailableException {
        return match ($response->status()) {
            400, 422 => new InvalidApiRequestException(self::SERVICE_NAME, 'Invalid request parameters'),
            401 => new AuthenticationExpiredException(self::SERVICE_NAME, 'Invalid credentials'),
            403 => new AuthenticationExpiredException(self::SERVICE_NAME, 'Insufficient permissions'),
            429 => new ExternalServiceUnavailableException(
                self::SERVICE_NAME,
                RetryAfterParser::parse($response->header('Retry-After')),
            ),
            default => new ExternalServiceUnavailableException(self::SERVICE_NAME),
        };
    }

    public function handleRedactedException(Exception $e): ExternalServiceUnavailableException
    {
        $this->logThrottle->logTransient(self::SERVICE_KEY, self::SERVICE_NAME . ' API redacted request failed', [
            'exception_class' => $e::class,
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME);
    }
}
