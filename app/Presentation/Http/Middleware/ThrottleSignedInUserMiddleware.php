<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\MissingRateLimiterException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the per-user 'api' limiter. MUST run AFTER ValidateSupabaseJwtMiddleware (keys on authenticated_user).
 *
 * Wraps ThrottleRequests rather than using 'throttle:api': Laravel's middleware priority list hoists
 * ThrottleRequests and its subclasses ahead of the 'api' group's SubstituteBindings, and so ahead of the JWT check.
 */
final readonly class ThrottleSignedInUserMiddleware
{
    public const string LIMITER = 'api';

    public function __construct(private ThrottleRequests $throttle) {}

    /**
     * @param Closure(Request): Response $next
     *
     * @throws ThrottleRequestsException
     * @throws MissingRateLimiterException
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->throttle->handle($request, $next, self::LIMITER);
    }
}
