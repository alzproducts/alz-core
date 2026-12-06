<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class RateLimitExceededExceptionMapper
{
    public static function logThenRenderDefault(ThrottleRequestsException $e, Request $request): null
    {
        Log::channel('security')->warning('Rate limit exceeded', [
            'event' => 'rate_limit.exceeded',
            'ip' => $request->ip(),
            'path' => $request->path(),
            'user_agent' => $request->userAgent(),
        ]);

        return null;
    }
}
