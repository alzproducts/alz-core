<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * MUST be declared AFTER the route's IP throttle, so a refused request is still rate limited, and BEFORE
 * ThrottleServiceCallerMiddleware, which keys on the caller this stores on the request.
 *
 * The IP allowlist applies unless the caller's config sets `allow_any_ip` to true; a blank allowlist refuses every IP.
 */
final readonly class AuthenticateServiceCallerMiddleware
{
    /** Request attribute holding the authenticated caller's key in config/service-callers.php. */
    public const string CALLER_ATTRIBUTE = 'service_caller';

    /**
     * @param string $caller Key in config/service-callers.php
     */
    public static function using(string $caller): string
    {
        return self::class . ':' . $caller;
    }

    /**
     * @param Closure(Request): Response $next
     *
     * @throws HttpException When the token or client IP is refused
     * @throws HttpResponseException
     */
    public function handle(Request $request, Closure $next, string $caller): Response
    {
        $token = $request->bearerToken() ?? '';
        $tokenHash = self::configValue($caller, 'token_sha256');

        if ($token === '' || !\hash_equals($tokenHash, \hash('sha256', $token))) {
            self::logRefusal($request, $caller, 'invalid_token');
            \abort(Response::HTTP_UNAUTHORIZED, 'Unauthorized.');
        }

        if (!self::ipAllowed($request, $caller)) {
            self::logRefusal($request, $caller, 'ip_not_allowed');
            \abort(Response::HTTP_FORBIDDEN, 'Forbidden.');
        }

        $request->attributes->set(self::CALLER_ATTRIBUTE, $caller);

        return $next($request);
    }

    private static function ipAllowed(Request $request, string $caller): bool
    {
        if (\config("service-callers.{$caller}.allow_any_ip") === true) {
            return true;
        }

        $allowedIps = \array_map(\trim(...), \explode(',', self::configValue($caller, 'allowed_ips')));

        return IpUtils::checkIp($request->ip() ?? '', $allowedIps);
    }

    private static function configValue(string $caller, string $key): string
    {
        $value = \config("service-callers.{$caller}.{$key}");

        return \is_string($value) ? \mb_trim($value) : '';
    }

    private static function logRefusal(Request $request, string $caller, string $reason): void
    {
        Log::channel('security')->warning('Service caller refused', [
            'event' => "api.service_caller.{$reason}",
            'caller' => $caller,
            'path' => $request->path(),
            'ip' => $request->ip(),
        ]);
    }
}
