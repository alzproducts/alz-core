<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MUST run BEFORE route resolution so `expectsJson()` is already true
 * when Laravel throws NotFoundHttpException for unmatched URLs.
 */
final readonly class ForceJsonResponseMiddleware
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*')) {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }
}
