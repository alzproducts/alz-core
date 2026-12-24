<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Infrastructure\Support\ApiBodyRedactor;
use App\Infrastructure\Support\RetryAfterParser;
use App\Infrastructure\Support\TransientLogThrottle;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

final readonly class LinnworksErrorHandler
{
    private const string SERVICE_NAME = 'Linnworks';

    private const string SERVICE_KEY = 'linnworks';

    private const array TRANSIENT_BAD_REQUEST_SIGNATURES = [
        'Connection Timeout Expired',
        'pre-login handshake',
        'timeout period elapsed',
    ];

    public function __construct(
        private TransientLogThrottle $logThrottle,
        private ApiBodyRedactor $redactor = new ApiBodyRedactor(LinnworksConfig::PERSONAL_FIELDS),
    ) {}

    /**
     * @param array<array-key, mixed> $sent
     */
    public function handleRequestException(
        RequestException $e,
        string $endpoint,
        array $sent,
    ): InvalidApiRequestException|AuthenticationExpiredException|ResourceNotFoundException|ExternalServiceUnavailableException {
        return match ($e->response->status()) {
            400, 414, 422 => $this->handleBadRequest($e, $sent),
            401, 403 => self::handleAuthenticationFailure($e),
            404 => self::handleNotFound($e, $endpoint),
            429 => self::handleRateLimit($e),
            default => $this->handleServerError($e),
        };
    }

    /**
     * @param array<array-key, mixed> $sent
     */
    private function handleBadRequest(RequestException $e, array $sent): InvalidApiRequestException|ExternalServiceUnavailableException
    {
        $rawMessage = $e->response->json('Message');
        $message = \is_string($rawMessage) ? $rawMessage : null;

        if ($message !== null && self::isTransientFailureMessage($message)) {
            return $this->handleTransientBadRequest($e, $message);
        }

        return $this->handlePermanentBadRequest($e, $message, $sent);
    }

    private function handleTransientBadRequest(RequestException $e, string $message): ExternalServiceUnavailableException
    {
        Log::warning(self::SERVICE_NAME . ' API transient failure reported as 400', [
            'status' => $e->response->status(),
            'response_message' => $message,
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    /**
     * @param array<array-key, mixed> $sent
     */
    private function handlePermanentBadRequest(RequestException $e, ?string $message, array $sent): InvalidApiRequestException
    {
        Log::error(self::SERVICE_NAME . ' API invalid request', [
            'status' => $e->response->status(),
            'error' => $e->getMessage(),
            'response_message' => $message ?? 'No message provided',
            'request_body' => $this->redactor->redactData($sent),
        ]);

        return new InvalidApiRequestException(
            self::SERVICE_NAME,
            $message ?? 'Invalid request parameters',
            $e,
        );
    }

    private static function isTransientFailureMessage(string $message): bool
    {
        return \array_any(
            self::TRANSIENT_BAD_REQUEST_SIGNATURES,
            static fn(string $signature): bool => \mb_stripos($message, $signature) !== false,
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

    private static function handleNotFound(RequestException $e, string $endpoint): ResourceNotFoundException
    {
        Log::warning(self::SERVICE_NAME . ' API resource not found', [
            'endpoint' => $endpoint,
            'error' => $e->getMessage(),
        ]);

        return ResourceNotFoundException::atEndpoint(self::SERVICE_NAME, $endpoint, $e);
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
