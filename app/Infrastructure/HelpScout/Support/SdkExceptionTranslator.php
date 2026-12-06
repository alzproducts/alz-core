<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout\Support;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Infrastructure\Support\RetryAfterParser;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use HelpScout\Api\Exception\AuthenticationException;
use HelpScout\Api\Exception\RateLimitExceededException;
use HelpScout\Api\Exception\ValidationErrorException;
use Illuminate\Support\Facades\Log;

final class SdkExceptionTranslator
{
    private const string SERVICE_NAME = 'HelpScout';

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $operation
     * @param callable(): T $operation
     * @param array<string, mixed> $logContext
     *
     * @return T
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     */
    public static function execute(callable $operation, string $context, array $logContext = []): mixed
    {
        try {
            return $operation();
        } catch (AuthenticationException $e) {
            throw self::handleAuthError($e, $context, $logContext);
        } catch (ValidationErrorException $e) {
            throw self::handleValidationError($e, $context, $logContext);
        } catch (ConnectException $e) {
            throw self::handleConnectionError($e, $context, $logContext);
        } catch (RateLimitExceededException $e) {
            throw self::handleRateLimit($e, $context, $logContext);
        } catch (ServerException $e) {
            throw self::handleServerError($e, $context, $logContext);
        } catch (ClientException $e) {
            throw self::handleClientError($e, $context, $logContext);
        }
    }

    /**
     * @param array<string, mixed> $logContext
     */
    private static function handleAuthError(
        AuthenticationException $e,
        string $context,
        array $logContext,
    ): AuthenticationExpiredException {
        Log::error(self::SERVICE_NAME . " authentication failed during {$context}", [
            ...$logContext,
            'error' => $e->getMessage(),
        ]);

        return new AuthenticationExpiredException(self::SERVICE_NAME, 'Authentication failed', $e);
    }

    /**
     * @param array<string, mixed> $logContext
     */
    private static function handleValidationError(
        ValidationErrorException $e,
        string $context,
        array $logContext,
    ): InvalidApiRequestException {
        $vndError = $e->getError();
        Log::error(self::SERVICE_NAME . " validation error during {$context}", [
            ...$logContext,
            'error' => $e->getMessage(),
            ...VndErrorFormatter::toLogContext($vndError),
        ]);

        return new InvalidApiRequestException(
            self::SERVICE_NAME,
            VndErrorFormatter::toMessage($vndError),
            $e,
        );
    }

    /**
     * @param array<string, mixed> $logContext
     */
    private static function handleConnectionError(
        ConnectException $e,
        string $context,
        array $logContext,
    ): ExternalServiceUnavailableException {
        Log::error(self::SERVICE_NAME . " connection failed during {$context}", [
            ...$logContext,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    /**
     * @param array<string, mixed> $logContext
     */
    private static function handleRateLimit(
        RateLimitExceededException $e,
        string $context,
        array $logContext,
    ): ExternalServiceUnavailableException {
        $retryAfter = RetryAfterParser::parse($e->getResponse()?->getHeaderLine('Retry-After'));

        Log::warning(self::SERVICE_NAME . " rate limited during {$context}", [
            ...$logContext,
            'retry_after' => $retryAfter,
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, $retryAfter, $e);
    }

    /**
     * @param array<string, mixed> $logContext
     */
    private static function handleServerError(
        ServerException $e,
        string $context,
        array $logContext,
    ): ExternalServiceUnavailableException {
        Log::error(self::SERVICE_NAME . " server error during {$context}", [
            ...$logContext,
            'status' => $e->getResponse()->getStatusCode(),
            'error' => $e->getMessage(),
        ]);

        return new ExternalServiceUnavailableException(self::SERVICE_NAME, previous: $e);
    }

    /**
     * @param array<string, mixed> $logContext
     */
    private static function handleClientError(
        ClientException $e,
        string $context,
        array $logContext,
    ): InvalidApiRequestException {
        $status = $e->getResponse()->getStatusCode();

        Log::error(self::SERVICE_NAME . " request rejected during {$context}", [
            ...$logContext,
            'status' => $status,
            'error' => $e->getMessage(),
        ]);

        return new InvalidApiRequestException(
            self::SERVICE_NAME,
            \sprintf('Request rejected with HTTP %d', $status),
            $e,
        );
    }
}
