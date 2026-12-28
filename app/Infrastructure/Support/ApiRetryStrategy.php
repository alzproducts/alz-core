<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

final class ApiRetryStrategy
{
    /**
     * @return Closure(Throwable): bool
     */
    public static function defaultRetry(): Closure
    {
        return static function (Throwable $exception): bool {
            if ($exception instanceof ConnectionException) {
                return true;
            }

            return $exception instanceof RequestException && self::isTransientAnswer($exception);
        };
    }

    /**
     * Skips a request that got no answer, since each of those can use up the whole timeout.
     */
    public static function answeredErrorsOnly(): Closure
    {
        return static fn(Throwable $exception): bool => $exception instanceof RequestException && self::isTransientAnswer($exception);
    }

    private static function isTransientAnswer(RequestException $exception): bool
    {
        return $exception->response->serverError() || $exception->response->status() === 429;
    }
}
