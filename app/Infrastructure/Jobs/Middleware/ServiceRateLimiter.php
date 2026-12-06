<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use Illuminate\Queue\Middleware\RateLimited;

final class ServiceRateLimiter
{
    public static function shopwiredApi(): RateLimited
    {
        return new RateLimited('shopwired-api');
    }

    public static function shopwiredApiBulk(): RateLimited
    {
        return new RateLimited('shopwired-api-bulk');
    }
}
