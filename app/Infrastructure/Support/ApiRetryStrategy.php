<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

final class ApiRetryStrategy
{
    public static function defaultRetry(): Closure
    {
        return static function (Throwable $exception): bool {
            if ($exception instanceof ConnectionException) {
                return true;
            }

            if ($exception instanceof RequestException) {
                return $exception->response->serverError()
                       || ($exception->response->status() === 429);
            }

            return false;
        };
    }
}
