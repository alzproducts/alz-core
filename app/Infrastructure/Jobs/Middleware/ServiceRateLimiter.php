<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use Illuminate\Queue\Middleware\RateLimited;

final class ServiceRateLimiter
{
    public const string SHOPWIRED_API = 'shopwired-api';

    public const string SHOPWIRED_API_BULK = 'shopwired-api-bulk';

    public const string SHOPWIRED_IMAGE_DOWNLOAD = 'shopwired-image-download';

    public static function shopwiredApi(): RateLimited
    {
        return new RateLimited(self::SHOPWIRED_API);
    }

    public static function shopwiredApiBulk(): RateLimited
    {
        return new RateLimited(self::SHOPWIRED_API_BULK);
    }

    public static function shopwiredImageDownload(): RateLimited
    {
        return new RateLimited(self::SHOPWIRED_IMAGE_DOWNLOAD);
    }
}
