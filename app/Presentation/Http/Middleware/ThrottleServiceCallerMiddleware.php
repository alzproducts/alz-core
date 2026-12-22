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
 * Applies the per-caller 'service-caller' limiter. MUST run AFTER AuthenticateServiceCallerMiddleware, whose
 * request attribute it keys on.
 *
 * Wraps ThrottleRequests for the reason given on ThrottleSignedInUserMiddleware.
 */
final readonly class ThrottleServiceCallerMiddleware
{
    public const string LIMITER = 'service-caller';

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
