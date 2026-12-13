<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * MUST be declared AFTER the route's `throttle:horizon-auth`, which counts the 401s this middleware returns.
 */
final readonly class HorizonBasicAuthMiddleware
{
    /**
     * @throws HttpResponseException When authentication fails
     * @throws HttpException When authentication fails or config invalid
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! (\app()->environment('local') && self::credentialsNotConfigured())) {
            $this->validateCredentials($request);
        }

        $response = $next($request);

        if (! ($response instanceof Response)) {
            throw new LogicException('Middleware pipeline must return Response instance');
        }

        return $response;
    }

    private static function credentialsNotConfigured(): bool
    {
        $username = \config('horizon.auth.username');
        $password = \config('horizon.auth.password');

        return (! \is_string($username) || ($username === ''))
            && (! \is_string($password) || ($password === ''));
    }

    /**
     * @throws HttpResponseException When credentials fail validation
     * @throws HttpException When credentials fail validation or config missing
     */
    private function validateCredentials(Request $request): void
    {
        $username = self::getConfigValue('username');
        $password = self::getConfigValue('password');

        if (! $this->credentialsMatch($username, $password, $request)) {
            Log::channel('security')->warning('Horizon Basic Auth refused', [
                'event' => 'horizon.basic_auth.failed',
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);

            \abort(401, 'Unauthorized', [
                'WWW-Authenticate' => 'Basic realm="Horizon Dashboard"',
            ]);
        }
    }

    /**
     * @throws HttpResponseException When config value missing or invalid
     * @throws HttpException When config value missing or invalid
     */
    private static function getConfigValue(string $key): string
    {
        $value = \config("horizon.auth.{$key}");

        if (! \is_string($value) || ($value === '')) {
            \abort(500, "Horizon {$key} not configured or invalid type");
        }

        return $value;
    }

    private function credentialsMatch(string $username, string $password, Request $request): bool
    {
        return \hash_equals($username, $request->getUser() ?? '')
            && \hash_equals($password, $request->getPassword() ?? '');
    }
}
