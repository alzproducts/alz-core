<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final readonly class RejectHoneypotMiddleware
{
    private const string DEFAULT_FIELD = 'spam.honeypot_value';

    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next, string $field = self::DEFAULT_FIELD): Response
    {
        $honeypotValue = $request->input($field);

        if ($honeypotValue !== null && $honeypotValue !== '') {
            Log::info('Honeypot triggered - spam submission blocked', [
                'ip' => $request->ip(),
                'path' => $request->path(),
                'field' => $field,
            ]);

            return new JsonResponse(
                ['id' => (string) Str::uuid()],
                Response::HTTP_OK,
            );
        }

        return $next($request);
    }
}
